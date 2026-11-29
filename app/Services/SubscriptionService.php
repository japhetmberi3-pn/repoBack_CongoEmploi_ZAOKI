<?php

namespace App\Services;

use App\Enums\CompanyMemberRole;
use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Models\User;
use App\Notifications\InvoicePaid;
use App\Notifications\SubscriptionActivated;
use App\Notifications\SubscriptionExpired;
use App\Notifications\SubscriptionExpiringSoon;
use App\Notifications\SubscriptionRequested;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie des formules ZAOKI (§ 3.3 du rapport de mise à jour) :
 * demande du recruteur → facture « en attente » → paiement constaté par l'équipe → activation
 * → relance avant échéance → expiration. Le renouvellement d'une même formule démarre à la fin
 * de la période en cours ; un changement de formule remplace immédiatement l'abonnement actif.
 */
class SubscriptionService
{
    // ------------------------------------------------------------------ Recruteur

    /** Demande de souscription ou de renouvellement : crée l'abonnement « en attente » et sa facture. */
    public function request(Company $company, Plan $plan, User $requester, ?string $paymentMethod = null): Subscription
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan_id' => "Cette formule n'est plus proposée."]);
        }

        $current = $company->activeSubscription;

        $subscription = DB::transaction(function () use ($company, $plan, $requester, $paymentMethod, $current) {
            // Verrou sur l'entreprise : deux clics simultanés ne créent pas deux demandes (ni deux factures)
            Company::whereKey($company->id)->lockForUpdate()->first();

            if ($company->subscriptions()->where('status', SubscriptionStatus::Pending->value)->exists()) {
                throw ValidationException::withMessages([
                    'plan_id' => 'Une demande est déjà en attente de paiement. Réglez ou annulez la facture correspondante.',
                ]);
            }

            $sub = new Subscription([
                'company_id' => $company->id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Pending,
                'amount' => $plan->price,
                'payment_method' => $paymentMethod,
                'payment_status' => 'pending',
                'is_renewal' => $current !== null && $current->plan_id === $plan->id && $current->ends_at !== null,
            ]);
            $sub->requested_by = $requester->id;
            $sub->save();

            $this->history($sub, $sub->is_renewal ? 'renewal_requested' : 'requested', $requester->id, ['plan' => $plan->slug]);
            $this->issueInvoice($sub, $plan, $paymentMethod);
            AuditLogger::log('subscription.requested', $sub, [], ['company_id' => $company->id, 'plan' => $plan->slug]);

            return $sub;
        });

        Notification::send($this->billingAdmins(), new SubscriptionRequested($subscription->load('company', 'plan')));

        return $subscription;
    }

    /** Le recruteur annule sa demande tant qu'elle n'est pas payée. */
    public function cancelRequest(Subscription $subscription, User $actor): Subscription
    {
        if ($subscription->status !== SubscriptionStatus::Pending) {
            throw ValidationException::withMessages(['subscription' => 'Seule une demande en attente peut être annulée.']);
        }

        DB::transaction(function () use ($subscription, $actor) {
            $subscription->update(['status' => SubscriptionStatus::Cancelled, 'payment_status' => null]);
            $subscription->invoices()->where('status', InvoiceStatus::Pending->value)->get()
                ->each(fn (Invoice $invoice) => $this->setInvoiceStatus($invoice, InvoiceStatus::Cancelled));
            $this->history($subscription, 'request_cancelled', $actor->id);
        });

        return $subscription;
    }

    // -------------------------------------------------------------- Administration

    /** Paiement constaté (Mobile Money, virement, espèces) → facture payée, abonnement activé. */
    public function markInvoicePaid(Invoice $invoice, User $admin, string $method, ?string $reference, ?int $amount = null): Invoice
    {
        DB::transaction(function () use ($invoice, $admin, $method, $reference, $amount) {
            // Verrou : deux encaissements simultanés de la même facture n'activent pas deux fois la formule
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->first();

            if ($locked->status !== InvoiceStatus::Pending) {
                throw ValidationException::withMessages(['invoice' => "Facture au statut « {$locked->status->label()} » : paiement impossible."]);
            }

            $invoice->payment_method = $method;
            $invoice->payment_reference = $reference;
            $invoice->amount = $amount ?? $invoice->amount;
            $invoice->status = InvoiceStatus::Paid;
            $invoice->paid_at = now();
            $invoice->recorded_by = $admin->id;
            $invoice->save();

            $sub = $invoice->subscription;

            if ($sub) {
                $sub->fill(['payment_method' => $method, 'payment_reference' => $reference, 'payment_status' => 'paid', 'amount' => $invoice->amount])->save();

                if ($sub->status === SubscriptionStatus::Pending) {
                    $this->activate($sub, $admin);
                }
            }

            AuditLogger::log('invoice.paid', $invoice, [], ['number' => $invoice->number, 'amount' => $invoice->amount, 'method' => $method]);
        });

        Notification::send($this->companyManagers($invoice->company), new InvoicePaid($invoice));

        return $invoice;
    }

    public function cancelInvoice(Invoice $invoice, User $admin, string $reason): Invoice
    {
        if ($invoice->status !== InvoiceStatus::Pending) {
            throw ValidationException::withMessages(['invoice' => 'Seule une facture en attente peut être annulée.']);
        }

        DB::transaction(function () use ($invoice, $admin, $reason) {
            $this->setInvoiceStatus($invoice, InvoiceStatus::Cancelled, $reason);

            if ($invoice->subscription?->status === SubscriptionStatus::Pending) {
                $invoice->subscription->update(['status' => SubscriptionStatus::Cancelled, 'payment_status' => null]);
                $this->history($invoice->subscription, 'request_cancelled', $admin->id, [], $reason);
            }

            AuditLogger::log('invoice.cancelled', $invoice, [], ['number' => $invoice->number], $reason);
        });

        return $invoice;
    }

    /**
     * Activation directe par l'équipe (geste commercial, paiement hors plateforme…).
     * La facture est émise automatiquement, payée si le paiement est déjà constaté.
     */
    public function activateManually(Company $company, Plan $plan, User $admin, array $data): Subscription
    {
        return DB::transaction(function () use ($company, $plan, $admin, $data) {
            $sub = new Subscription([
                ...$data,
                'company_id' => $company->id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Pending,
                'amount' => $data['amount'] ?? $plan->price,
            ]);
            $sub->save();

            $invoice = $this->issueInvoice($sub, $plan, $data['payment_method'] ?? null, $sub->amount);

            if (($data['payment_status'] ?? null) === 'paid') {
                $invoice->forceFill([
                    'status' => InvoiceStatus::Paid,
                    'paid_at' => now(),
                    'payment_reference' => $data['payment_reference'] ?? null,
                    'recorded_by' => $admin->id,
                ])->save();
            }

            $start = isset($data['starts_at']) ? now()->parse($data['starts_at']) : null;

            return $this->activate($sub, $admin, $start, isset($data['ends_at']) ? now()->parse($data['ends_at']) : null);
        });
    }

    /** Renouvellement par l'équipe : nouvelle période à la suite de l'abonnement donné. */
    public function renew(Subscription $subscription, User $admin, array $payment): Subscription
    {
        if (! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Expired], true)) {
            throw ValidationException::withMessages(['subscription' => 'Seul un abonnement actif ou expiré peut être renouvelé.']);
        }

        return DB::transaction(function () use ($subscription, $admin, $payment) {
            $plan = $subscription->plan;
            $next = new Subscription([
                'company_id' => $subscription->company_id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Pending,
                'amount' => $payment['amount'] ?? $plan->price,
                'payment_method' => $payment['payment_method'] ?? null,
                'payment_reference' => $payment['payment_reference'] ?? null,
                'payment_status' => 'paid',
                'is_renewal' => $subscription->status === SubscriptionStatus::Active,
            ]);
            $next->save();

            $this->issueInvoice($next, $plan, $next->payment_method, $next->amount)->forceFill([
                'status' => InvoiceStatus::Paid,
                'paid_at' => now(),
                'payment_reference' => $next->payment_reference,
                'recorded_by' => $admin->id,
            ])->save();

            return $this->activate($next, $admin);
        });
    }

    // -------------------------------------------------------------------- Cycle

    /**
     * Rend un abonnement actif. Renouvellement : démarre à la fin de la période en cours.
     * Changement de formule : l'abonnement en cours est remplacé immédiatement.
     */
    public function activate(Subscription $sub, User $actor, ?CarbonInterface $start = null, ?CarbonInterface $end = null): Subscription
    {
        $company = $sub->company()->first();
        $current = $company->activeSubscription()->first();
        $plan = $sub->plan()->first();

        if ($start === null && $sub->is_renewal && $current && $current->ends_at?->isFuture()) {
            $start = $current->ends_at->copy();
        } else {
            $start ??= now();

            $company->subscriptions()
                ->where('status', SubscriptionStatus::Active->value)
                ->whereKeyNot($sub->id)
                ->get()
                ->each(function (Subscription $old) use ($actor) {
                    $old->update(['status' => SubscriptionStatus::Cancelled, 'ends_at' => now()]);
                    $this->history($old, 'replaced', $actor->id);
                });
        }

        $sub->status = SubscriptionStatus::Active;
        $sub->starts_at = $start;
        $sub->ends_at = $end ?? $this->periodEnd($plan, $start);
        $sub->activated_by = $actor->id;
        $sub->save();

        $this->history($sub, $sub->is_renewal ? 'renewed' : 'activated', $actor->id, [
            'plan' => $plan->slug, 'starts_at' => $sub->starts_at->toIso8601String(), 'ends_at' => $sub->ends_at?->toIso8601String(),
        ]);
        AuditLogger::log('subscription.activated', $sub, [], ['company_id' => $company->id, 'plan' => $plan->slug]);

        DB::afterCommit(fn () => Notification::send($this->companyManagers($company), new SubscriptionActivated($sub->load('plan'))));

        return $sub;
    }

    /** Fin de période : ponctuelle = durée de publication ; mensuel = 1 mois ; annuel = 1 an. */
    public function periodEnd(Plan $plan, CarbonInterface $start): CarbonInterface
    {
        return match ($plan->billing_period) {
            'one_time' => $start->copy()->addDays($plan->job_duration_days),
            'yearly' => $start->copy()->addYear(),
            default => $start->copy()->addMonth(),
        };
    }

    /** Tâche planifiée : abonnements arrivés à échéance → expirés, entreprise prévenue (sauf renouvellement déjà payé). */
    public function expireOutdated(): int
    {
        $count = 0;

        Subscription::where('status', SubscriptionStatus::Active->value)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->with(['company', 'plan'])
            ->chunkById(100, function ($subs) use (&$count) {
                foreach ($subs as $sub) {
                    $sub->update(['status' => SubscriptionStatus::Expired]);
                    SubscriptionHistory::create(['subscription_id' => $sub->id, 'action' => 'expired']);

                    if ($sub->company && ! $sub->company->activeSubscription()->exists()) {
                        Notification::send($this->companyManagers($sub->company), new SubscriptionExpired($sub));
                    }

                    $count++;
                }
            });

        return $count;
    }

    /** Tâche planifiée : échéance dans N jours et aucun renouvellement prévu → relance unique. */
    public function remindExpiring(int $days): int
    {
        $count = 0;

        Subscription::where('status', SubscriptionStatus::Active->value)
            ->whereNull('expiry_reminded_at')
            ->whereBetween('ends_at', [now(), now()->addDays($days)])
            ->with(['company', 'plan'])
            ->chunkById(100, function ($subs) use (&$count) {
                foreach ($subs as $sub) {
                    $renewed = Subscription::where('company_id', $sub->company_id)
                        ->where('status', SubscriptionStatus::Active->value)
                        ->where('starts_at', '>=', $sub->ends_at)
                        ->exists();

                    if (! $renewed && $sub->company) {
                        Notification::send($this->companyManagers($sub->company), new SubscriptionExpiringSoon($sub));
                        $count++;
                    }

                    DB::table('subscriptions')->where('id', $sub->id)->update(['expiry_reminded_at' => now()]);
                }
            });

        return $count;
    }

    // ------------------------------------------------------------------ Outils

    /** Utilisation de la formule : affichée au recruteur pour anticiper les restrictions de quota. */
    public function usage(Company $company): array
    {
        $sub = $company->activeSubscription;
        $plan = $company->currentPlan();
        $active = $company->jobOffers()->whereIn('status', ['pending', 'published'])->count();
        $perPeriod = $plan?->features['jobs_per_subscription'] ?? null;
        $usedInPeriod = $perPeriod !== null && $sub ? $this->jobsSubmittedDuring($company, $sub) : null;

        $canSubmit = $plan !== null
            && ($plan->max_active_jobs === null || $active < $plan->max_active_jobs)
            && ($perPeriod === null || $usedInPeriod < $perPeriod);

        return [
            'plan' => $plan?->only('id', 'slug', 'name', 'price', 'currency', 'billing_period', 'max_active_jobs', 'job_duration_days', 'max_recruiters', 'features'),
            'subscription' => $sub?->only('id', 'status', 'starts_at', 'ends_at', 'is_renewal'),
            'active_jobs' => $active,
            'max_active_jobs' => $plan?->max_active_jobs,
            'jobs_per_subscription' => $perPeriod,
            'jobs_used_this_period' => $usedInPeriod,
            'recruiters' => $company->activeMembers()->count(),
            'max_recruiters' => $plan ? $plan->max_recruiters : 1,
            'can_submit_job' => $canSubmit,
            'pending_request' => $company->subscriptions()->where('status', SubscriptionStatus::Pending->value)
                ->with('plan:id,slug,name')->latest()->first()?->only('id', 'plan', 'amount', 'created_at'),
            'renewal_scheduled' => $sub && $company->subscriptions()->where('status', SubscriptionStatus::Active->value)
                ->where('starts_at', '>=', $sub->ends_at ?? now()->addCentury())->exists(),
        ];
    }

    /** Offres soumises pendant la période de l'abonnement (hors brouillons et refus). */
    public function jobsSubmittedDuring(Company $company, Subscription $sub, ?int $exceptJobId = null): int
    {
        return $company->jobOffers()
            ->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', $sub->starts_at)
            ->whereNotIn('status', ['draft', 'rejected'])
            ->when($exceptJobId, fn ($q) => $q->whereKeyNot($exceptJobId))
            ->count();
    }

    /** Propriétaires et administrateurs de l'entreprise : destinataires des messages de facturation. */
    public function companyManagers(Company $company): Collection
    {
        return $company->activeMembers()
            ->wherePivotIn('role', [CompanyMemberRole::Owner->value, CompanyMemberRole::Admin->value])
            ->get();
    }

    private function billingAdmins(): Collection
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', Role::ADMIN))->get();
    }

    private function issueInvoice(Subscription $sub, Plan $plan, ?string $method, ?int $amount = null): Invoice
    {
        $invoice = new Invoice([
            'company_id' => $sub->company_id,
            'subscription_id' => $sub->id,
            'plan_id' => $plan->id,
            'label' => 'ZAOKI — '.$plan->name.($plan->billing_period === 'one_time' ? '' : ($plan->billing_period === 'yearly' ? ' (1 an)' : ' (1 mois)')),
            'amount' => $amount ?? $plan->price,
            'currency' => $plan->currency,
            'payment_method' => $method,
            'issued_at' => now(),
            'due_at' => now()->addDays(config('zaoki.billing.invoice_due_days')),
        ]);
        $invoice->number = Invoice::nextNumber();
        $invoice->status = InvoiceStatus::Pending;
        $invoice->save();

        return $invoice;
    }

    private function setInvoiceStatus(Invoice $invoice, InvoiceStatus $status, ?string $note = null): void
    {
        $invoice->status = $status;
        $invoice->notes = $note ? trim(($invoice->notes ? $invoice->notes."\n" : '').$note) : $invoice->notes;
        $invoice->save();
    }

    private function history(Subscription $sub, string $action, ?int $actorId, array $changes = [], ?string $note = null): void
    {
        SubscriptionHistory::create([
            'subscription_id' => $sub->id,
            'actor_id' => $actorId,
            'action' => $action,
            'changes' => $changes ?: null,
            'note' => $note,
        ]);
    }
}
