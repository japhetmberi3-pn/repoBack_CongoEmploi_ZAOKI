<?php

namespace App\Enums;

enum ReportCategory: string
{
    use EnumHelpers;

    case Fraud = 'fraud';
    case Scam = 'scam';
    case Inappropriate = 'inappropriate';
    case Discrimination = 'discrimination';
    case Spam = 'spam';
    case AbusiveBehavior = 'abusive_behavior';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Fraud => 'Fraude',
            self::Scam => 'Arnaque',
            self::Inappropriate => 'Contenu inapproprié',
            self::Discrimination => 'Discrimination',
            self::Spam => 'Spam',
            self::AbusiveBehavior => 'Comportement abusif',
            self::Other => 'Autre',
        };
    }
}
