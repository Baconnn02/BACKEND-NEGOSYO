<?php

namespace App\Http\Resources;

use App\Enums\ReviewStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MunicipalReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof ReviewStatus ? $this->status->value : (string) $this->status;

        return [
            'id' => $this->id,
            'business_plan_id' => $this->business_plan_id,
            'status' => $status,
            'comments' => $this->comments,
            'recommendations' => $this->recommendations,
            'disclaimer_acknowledged' => (bool) $this->disclaimer_acknowledged,
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? [
                'id' => $this->reviewer->id,
                'name' => $this->reviewer->name,
                'email' => $this->reviewer->email,
            ] : null),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
