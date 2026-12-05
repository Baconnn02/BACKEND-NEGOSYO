<?php

namespace App\Enums;

enum PlanStatus: string
{
    case Draft = 'draft';
    case SubmittedForGuidance = 'submitted_for_guidance';
    case UnderReview = 'under_review';
    case RevisionRequested = 'revision_requested';
    case GuidanceProvided = 'guidance_provided';
    case Closed = 'closed';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
