<?php

namespace App\Http\Resources;

use App\Enums\RegistrationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrainingRegistrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof RegistrationStatus ? $this->status->value : (string) $this->status;

        return [
            'id' => $this->id,
            'training_program_id' => $this->training_program_id,
            'user_id' => $this->user_id,
            'status' => $status,
            'registered_at' => $this->registered_at?->toIso8601String(),
            'attendance_marked_at' => $this->attendance_marked_at?->toIso8601String(),
            'notes' => $this->notes,
            'participant' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'barangay' => $this->user->entrepreneurProfile?->barangay,
                'phone' => $this->user->entrepreneurProfile?->phone,
            ]),
            'training_program' => $this->whenLoaded('trainingProgram', fn () => [
                'id' => $this->trainingProgram->id,
                'title' => $this->trainingProgram->title,
                'location' => $this->trainingProgram->location,
                'schedule_start' => $this->trainingProgram->schedule_start?->toIso8601String(),
                'schedule_end' => $this->trainingProgram->schedule_end?->toIso8601String(),
                'status' => $this->trainingProgram->status?->value ?? (string) $this->trainingProgram->status,
            ]),
        ];
    }
}
