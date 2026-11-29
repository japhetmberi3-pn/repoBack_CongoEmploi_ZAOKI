<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Factures : suivi des paiements et encaissement manuel (Mobile Money, virement, espèces). */
class InvoiceController extends Controller
{
    public function __construct(private SubscriptionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'company_id' => ['nullable', 'integer'],
            'overdue' => ['nullable', 'boolean'],
        ]);

        $invoices = Invoice::with(['company:id,public_name', 'plan:id,slug,name'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->company_id, fn ($q, $id) => $q->where('company_id', $id))
            ->when($request->boolean('overdue'), fn ($q) => $q->where('status', InvoiceStatus::Pending->value)->where('due_at', '<', now()))
            ->latest('issued_at')
            ->paginate(30);

        return response()->json($invoices);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return response()->json(['data' => $invoice->load(['company:id,public_name,legal_name', 'plan', 'subscription'])]);
    }

    /** Constater un paiement : la facture passe « payée » et la formule est activée. */
    public function pay(Request $request, Invoice $invoice): JsonResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(config('zaoki.billing.payment_methods'))],
            'payment_reference' => ['required_unless:payment_method,cash,manual', 'nullable', 'string', 'max:100'],
            'amount' => ['nullable', 'integer', 'min:0'], // offre Enterprise sur devis
        ]);

        $this->service->markInvoicePaid($invoice, $request->user(), $data['payment_method'], $data['payment_reference'] ?? null, $data['amount'] ?? null);

        return response()->json(['data' => $invoice->fresh()->load('subscription')]);
    }

    public function cancel(Request $request, Invoice $invoice): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);

        $this->service->cancelInvoice($invoice, $request->user(), $data['reason']);

        return response()->json(['data' => $invoice->fresh()]);
    }
}
