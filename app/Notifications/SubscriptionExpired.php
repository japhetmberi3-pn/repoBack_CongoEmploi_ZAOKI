<?php

namespace App\Notifications;

use App\Models\Subscription;

class SubscriptionExpired extends BaseNotification
{
    public function __construct(public Subscription $subscription) {}

    protected function event(): string
    {
        return 'subscription_expiring';
    }

    protected function title(): string
    {
        return 'Votre formule a expiré';
    }

    protected function body(): string
    {
        return "Votre formule {$this->subscription->plan->name} a expiré. Vos offres publiées restent visibles jusqu'à leur date de clôture, mais vous ne pouvez plus en soumettre de nouvelles sans formule active.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("recruteur/entreprises/{$this->subscription->company_id}/abonnement");
    }

    protected function payload(): array
    {
        return ['subscription_id' => $this->subscription->id, 'company_id' => $this->subscription->company_id];
    }
}
