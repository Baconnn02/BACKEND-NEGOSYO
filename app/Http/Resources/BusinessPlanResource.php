<?php

namespace App\Http\Resources;

use App\Enums\PlanStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof PlanStatus ? $this->status->value : (string) $this->status;

        return [
            'id' => $this->id,
            'business_idea_id' => $this->business_idea_id,
            'user_id' => $this->user_id,
            'title' => $this->title,
            'executive_summary' => $this->executive_summary,
            'business_description' => $this->business_description,
            'products_services' => $this->products_services,
            'target_market' => $this->target_market,
            'marketing_plan' => $this->marketing_plan,
            'operational_plan' => $this->operational_plan,
            'startup_cost_estimates' => $this->startup_cost_estimates ?? [],
            'financial_projections' => $this->financial_projections ?? [
                'disclaimer' => '',
                'assumptions' => [],
                'monthly_estimates' => [],
            ],
            'risk_analysis' => $this->risk_analysis,
            'assumptions_notes' => $this->assumptions_notes,
            'status' => $status,
            'current_version' => (int) $this->current_version,
            'model_name' => $this->model_name,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'idea' => $this->whenLoaded('businessIdea', fn () => [
                'id' => $this->businessIdea->id,
                'business_name' => $this->businessIdea->business_name,
                'proposed_location' => $this->businessIdea->proposed_location,
                'estimated_capital' => (float) $this->businessIdea->estimated_capital,
                'category' => $this->businessIdea->relationLoaded('category')
                    ? $this->businessIdea->category?->name
                    : null,
            ]),
            'owner' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'barangay' => $this->user->entrepreneurProfile?->barangay,
            ]),
            'versions' => BusinessPlanVersionResource::collection($this->whenLoaded('versions')),
            'reviews' => MunicipalReviewResource::collection($this->whenLoaded('municipalReviews')),
            'latest_review' => new MunicipalReviewResource($this->whenLoaded('latestReview')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
