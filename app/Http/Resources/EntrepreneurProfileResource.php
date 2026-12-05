<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EntrepreneurProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'phone' => $this->phone,
            'barangay' => $this->barangay,
            'address_details' => $this->address_details,
            'skills' => $this->skills ?? [],
            'interests' => $this->interests ?? [],
            'business_experience' => $this->business_experience,
            'available_capital' => $this->available_capital !== null ? (float) $this->available_capital : null,
            'education_level' => $this->education_level,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
