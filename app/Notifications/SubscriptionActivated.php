<?php

namespace App\Notifications;

use App\Models\Subscription;

class SubscriptionActivated extends BaseNotification
{
    public function __construct(public Subscription $subscription) {}

    protected function event(): string
    {
        return 'subscription_status';
    }

    protected function title(): string
    {
        return $this->subscription->is_renewal ? 'Formule renouvelée' : 'Formule activée';
    }

    protected function body(): string
    {
        $tz = 'Africa/Brazzaville';
        $from = $this->subscription->starts_at->timezone($tz)->format('d/m/Y');
        $to = $this->subscription->ends_at?->timezone($tz)->format('d/m/Y');

        return "Votre formule {$this->subscription->plan->name} est active du $from".($to ? " au $to" : '').'. Vous pouvez soumettre vos offres à publication.';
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
