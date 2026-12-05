<?php

namespace App\Enums;

enum IdeaStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Evaluated = 'evaluated';
    case PlanGenerated = 'plan_generated';
    case Archived = 'archived';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
