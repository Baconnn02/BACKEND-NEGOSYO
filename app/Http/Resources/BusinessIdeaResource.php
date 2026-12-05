<?php

namespace App\Http\Resources;

use App\Enums\IdeaStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessIdeaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof IdeaStatus ? $this->status->value : (string) $this->status;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'category_id' => $this->category_id,
            'business_name' => $this->business_name,
            'description' => $this->description,
            'products_services' => $this->products_services,
            'proposed_location' => $this->proposed_location,
            'estimated_capital' => (float) $this->estimated_capital,
            'target_customers' => $this->target_customers,
            'business_goals' => $this->business_goals,
            'status' => $status,
            'category' => new BusinessCategoryResource($this->whenLoaded('category')),
            'owner' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'barangay' => $this->user->entrepreneurProfile?->barangay,
            ]),
            'latest_evaluation' => new AiEvaluationResource($this->whenLoaded('latestEvaluation')),
            'evaluations' => AiEvaluationResource::collection($this->whenLoaded('aiEvaluations')),
            'plans_count' => $this->whenCounted('businessPlans'),
            'evaluations_count' => $this->whenCounted('aiEvaluations'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
