<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Facture d'une formule (publication ponctuelle ou abonnement). Montants en XAF, sans décimales. */
class Invoice extends Model
{
    protected $fillable = [
        'company_id', 'subscription_id', 'plan_id', 'label', 'amount', 'currency',
        'payment_method', 'payment_reference', 'issued_at', 'due_at', 'notes',
    ];

    protected $casts = [
        'status' => InvoiceStatus::class,
        'issued_at' => 'datetime',
        'due_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Numéro séquentiel par année : ZAO-2026-000001 (à appeler dans une transaction). */
    public static function nextNumber(): string
    {
        $prefix = config('zaoki.billing.invoice_prefix').'-'.now()->year.'-';

        $last = DB::table('invoices')->where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
