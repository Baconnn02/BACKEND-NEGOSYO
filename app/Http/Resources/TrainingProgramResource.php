<?php

namespace App\Http\Resources;

use App\Enums\TrainingStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingProgramResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof TrainingStatus ? $this->status->value : (string) $this->status;
        $activeCount = (int) ($this->active_registrations_count ?? $this->registrations_count ?? 0);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'trainer_name' => $this->trainer_name,
            'location' => $this->location,
            'schedule_start' => $this->schedule_start?->toIso8601String(),
            'schedule_end' => $this->schedule_end?->toIso8601String(),
            'capacity' => (int) $this->capacity,
            'registered_count' => $activeCount,
            'slots_remaining' => max(0, (int) $this->capacity - $activeCount),
            'status' => $status,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ] : null),
            'my_registration' => $this->when(
                isset($this->my_registration),
                fn () => $this->my_registration ? new TrainingRegistrationResource($this->my_registration) : null,
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
