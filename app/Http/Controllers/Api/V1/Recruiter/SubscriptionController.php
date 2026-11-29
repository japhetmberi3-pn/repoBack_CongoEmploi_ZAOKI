<?php

namespace App\Http\Controllers\Api\V1\Recruiter;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Espace « Abonnement et factures » du recruteur (§ 3.3).
 * Consultation : tout membre de l'entreprise. Souscription et factures : propriétaire ou administrateur.
 */
class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionService $service) {}

    /** Formule en cours, quotas utilisés et demande en attente. */
    public function show(Company $company): JsonResponse
    {
        Gate::authorize('manage', $company);

        return response()->json(['data' => $this->service->usage($company)]);
    }

    public function history(Company $company): JsonResponse
    {
        Gate::authorize('administer', $company);

        $subs = $company->subscriptions()->with('plan:id,slug,name')->latest()->paginate(20);

        return response()->json($subs);
    }

    /** Souscrire, changer de formule ou renouveler : crée une facture à régler. */
    public function store(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('administer', $company);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'payment_method' => ['nullable', Rule::in(config('zaoki.billing.payment_methods'))],
        ]);

        $subscription = $this->service->request($company, Plan::findOrFail($data['plan_id']), $request->user(), $data['payment_method'] ?? null);
        $invoice = $subscription->invoices()->latest('id')->first();

        return response()->json([
            'message' => 'Demande enregistrée. Votre formule sera activée dès réception du paiement.',
            'data' => [
                'subscription' => $subscription->only('id', 'status', 'is_renewal', 'amount'),
                'invoice' => $invoice?->only('id', 'number', 'label', 'amount', 'currency', 'status', 'due_at'),
                'payment_instructions' => config('zaoki.billing.payment_instructions'),
            ],
        ], 201);
    }

    public function cancel(Request $request, Company $company, Subscription $subscription): JsonResponse
    {
        Gate::authorize('administer', $company);
        abort_unless($subscription->company_id === $company->id, 404);

        $this->service->cancelRequest($subscription, $request->user());

        return response()->json(['message' => 'Demande annulée.', 'data' => $subscription->only('id', 'status')]);
    }

    public function invoices(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('administer', $company);

        return response()->json($company->invoices()->latest('issued_at')->paginate(20, [
            'id', 'number', 'label', 'amount', 'currency', 'status', 'payment_method', 'payment_reference', 'issued_at', 'due_at', 'paid_at',
        ]));
    }

    /** Détail d'une facture (données nécessaires à l'édition PDF côté frontend). */
    public function invoice(Company $company, Invoice $invoice): JsonResponse
    {
        Gate::authorize('administer', $company);
        abort_unless($invoice->company_id === $company->id, 404);

        return response()->json(['data' => [
            ...$invoice->only('id', 'number', 'label', 'amount', 'currency', 'payment_method', 'payment_reference', 'issued_at', 'due_at', 'paid_at'),
            'status' => $invoice->status->value,
            'status_label' => $invoice->status->label(),
            'customer' => $company->only('legal_name', 'public_name', 'registration_number', 'address', 'email', 'phone'),
            'issuer' => ['name' => 'ZAOKI'],
            'payment_instructions' => $invoice->status->value === 'pending' ? config('zaoki.billing.payment_instructions') : null,
        ]]);
    }
}
