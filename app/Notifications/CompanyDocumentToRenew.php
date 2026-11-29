<?php

namespace App\Notifications;

use App\Models\CompanyDocument;

class CompanyDocumentToRenew extends BaseNotification
{
    public function __construct(public CompanyDocument $document) {}

    protected function event(): string
    {
        return 'document_to_renew';
    }

    protected function title(): string
    {
        return 'Un justificatif doit être renouvelé';
    }

    protected function body(): string
    {
        return "Le justificatif « {$this->document->type->label()} » a dépassé sa date de validité. Déposez une version à jour pour conserver la vérification de votre entreprise.";
    }

    protected function payload(): array
    {
        return ['company_id' => $this->document->company_id, 'company_document_id' => $this->document->id];
    }
}
