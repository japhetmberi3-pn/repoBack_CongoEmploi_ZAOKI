<?php

namespace App\Notifications;

use App\Models\Company;

class CompanyVerificationDecided extends BaseNotification
{
    public function __construct(public Company $company, public ?string $reason = null) {}

    protected function event(): string
    {
        return 'moderation_decision';
    }

    protected function title(): string
    {
        return 'Vérification de votre entreprise';
    }

    protected function body(): string
    {
        $text = "Statut de vérification de « {$this->company->public_name} » : {$this->company->verification_status->label()}.";

        return $this->reason ? "$text Motif : {$this->reason}" : $text;
    }

    protected function payload(): array
    {
        return ['company_id' => $this->company->id, 'status' => $this->company->verification_status->value];
    }
}
