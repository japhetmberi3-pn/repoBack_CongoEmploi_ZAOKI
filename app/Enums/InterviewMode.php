<?php

namespace App\Enums;

enum InterviewMode: string
{
    use EnumHelpers;

    case InPerson = 'in_person';
    case Phone = 'phone';
    case Video = 'video';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'Présentiel',
            self::Phone => 'Téléphone',
            self::Video => 'Visioconférence externe',
        };
    }
}
