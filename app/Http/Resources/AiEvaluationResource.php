<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiEvaluationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'business_idea_id' => $this->business_idea_id,
            'overall_summary' => $this->overall_summary,
            'strengths' => $this->strengths ?? [],
            'weaknesses' => $this->weaknesses ?? [],
            'opportunities' => $this->opportunities ?? [],
            'risks' => $this->risks ?? [],
            'target_market_suggestions' => $this->target_market_suggestions ?? [],
            'missing_information' => $this->missing_information ?? [],
            'improvement_recommendations' => $this->improvement_recommendations ?? [],
            'potential_challenges' => $this->potential_challenges ?? [],
            'advisory_disclaimer' => $this->advisory_disclaimer,
            'model_name' => $this->model_name,
            'prompt_version' => $this->prompt_version,
            'status' => $this->status,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
