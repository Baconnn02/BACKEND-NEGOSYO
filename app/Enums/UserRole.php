<?php

namespace App\Enums;

enum UserRole: string
{
    case Entrepreneur = 'entrepreneur';
    case MunicipalPersonnel = 'municipal_personnel';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Entrepreneur => 'Entrepreneur',
            self::MunicipalPersonnel => 'Municipal Personnel',
            self::Admin => 'Administrator',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
