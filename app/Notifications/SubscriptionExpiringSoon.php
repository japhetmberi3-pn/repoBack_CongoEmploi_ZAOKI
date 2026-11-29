<?php

namespace App\Notifications;

use App\Models\Subscription;

class SubscriptionExpiringSoon extends BaseNotification
{
    public function __construct(public Subscription $subscription) {}

    protected function event(): string
    {
        return 'subscription_expiring';
    }

    protected function title(): string
    {
        return 'Votre formule arrive à échéance';
    }

    protected function body(): string
    {
        $date = $this->subscription->ends_at->timezone('Africa/Brazzaville')->format('d/m/Y');

        return "Votre formule {$this->subscription->plan->name} prend fin le $date. Renouvelez-la pour continuer à soumettre des offres ; les offres déjà publiées restent en ligne jusqu'à leur date de clôture.";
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
