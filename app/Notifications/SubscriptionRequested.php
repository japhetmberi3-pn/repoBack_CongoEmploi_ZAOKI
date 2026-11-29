<?php

namespace App\Notifications;

use App\Models\Subscription;

/** Pour l'équipe : une entreprise demande une formule (facture à encaisser). */
class SubscriptionRequested extends BaseNotification
{
    public function __construct(public Subscription $subscription) {}

    protected function event(): string
    {
        return 'subscription_requested';
    }

    protected function title(): string
    {
        return 'Nouvelle demande de formule';
    }

    protected function body(): string
    {
        $amount = number_format((int) $this->subscription->amount, 0, ',', ' ');

        return "« {$this->subscription->company->public_name} » demande la formule {$this->subscription->plan->name} ($amount FCFA). Paiement à constater.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend('admin/abonnements');
    }

    protected function payload(): array
    {
        return ['subscription_id' => $this->subscription->id, 'company_id' => $this->subscription->company_id];
    }
}
