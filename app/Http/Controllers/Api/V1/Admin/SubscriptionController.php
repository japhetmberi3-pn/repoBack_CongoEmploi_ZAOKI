<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionHistory;
use App\Services\AuditLogger;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Gestion des abonnements par l'équipe (pas d'encaissement en ligne en V1).
 * Aucune donnée bancaire n'est enregistrée : seulement une référence de paiement.
 * Les demandes des recruteurs se règlent via /admin/invoices/{id}/pay.
 */
class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['company_id' => ['nullable', 'integer'], 'status' => ['nullable', Rule::enum(SubscriptionStatus::class)]]);

        $subs = Subscription::with(['company:id,public_name', 'plan:id,name,slug', 'invoices:id,subscription_id,number,status,amount'])
            ->when($request->company_id, fn ($q, $id) => $q->where('company_id', $id))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(30);

        return response()->json($subs);
    }

    /** Activer une formule pour une entreprise (remplace l'abonnement actif éventuel) ; la facture est émise automatiquement. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_method' => ['nullable', Rule::in(config('zaoki.billing.payment_methods'))],
            'payment_status' => ['nullable', Rule::in(['pending', 'paid', 'failed', 'refunded'])],
            'amount' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $subscription = $this->service->activateManually(
            Company::findOrFail($data['company_id']),
            Plan::findOrFail($data['plan_id']),
            $request->user(),
            collect($data)->except(['company_id', 'plan_id'])->all(),
        );

        return response()->json(['data' => $subscription->load('plan', 'invoices')], 201);
    }

    /** Renouveler pour une période (paiement constaté) : démarre à la fin de la période en cours. */
    public function renew(Request $request, Subscription $subscription): JsonResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(config('zaoki.billing.payment_methods'))],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'amount' => ['nullable', 'integer', 'min:0'],
        ]);

        $next = $this->service->renew($subscription->load('plan'), $request->user(), $data);

        return response()->json(['data' => $next->load('plan', 'invoices')], 201);
    }

    public function cancel(Request $request, Subscription $subscription): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);

        $subscription->update(['status' => SubscriptionStatus::Cancelled, 'ends_at' => now()]);
        $this->history($subscription, 'cancelled', $request->user()->id, [], $data['reason']);
        AuditLogger::log('subscription.cancelled', $subscription, [], [], $data['reason']);

        return response()->json(['data' => $subscription]);
    }

    private function history(Subscription $sub, string $action, int $actorId, array $changes = [], ?string $note = null): void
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
