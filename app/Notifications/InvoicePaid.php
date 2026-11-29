<?php

namespace App\Notifications;

use App\Models\Invoice;

class InvoicePaid extends BaseNotification
{
    public function __construct(public Invoice $invoice) {}

    protected function event(): string
    {
        return 'subscription_status';
    }

    protected function title(): string
    {
        return "Paiement reçu — facture {$this->invoice->number}";
    }

    protected function body(): string
    {
        $amount = number_format($this->invoice->amount, 0, ',', ' ');

        return "Nous avons bien reçu votre paiement de $amount FCFA pour « {$this->invoice->label} ». Votre facture est disponible dans votre espace.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("recruteur/entreprises/{$this->invoice->company_id}/factures/{$this->invoice->id}");
    }

    protected function payload(): array
    {
        return ['invoice_id' => $this->invoice->id, 'company_id' => $this->invoice->company_id];
    }
}
