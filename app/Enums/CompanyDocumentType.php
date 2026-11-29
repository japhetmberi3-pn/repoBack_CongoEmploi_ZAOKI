<?php

namespace App\Enums;

enum CompanyDocumentType: string
{
    use EnumHelpers;

    case Rccm = 'rccm';
    case Niu = 'niu';
    case TaxCertificate = 'tax_certificate';
    case IdCard = 'id_card';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rccm => 'RCCM',
            self::Niu => 'NIU',
            self::TaxCertificate => 'Attestation fiscale',
            self::IdCard => 'Pièce d\'identité du représentant',
            self::Other => 'Autre',
        };
    }
}
