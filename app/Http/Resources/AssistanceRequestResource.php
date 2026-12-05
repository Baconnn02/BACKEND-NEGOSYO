<?php

namespace App\Http\Resources;

use App\Enums\AssistanceStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssistanceRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof AssistanceStatus ? $this->status->value : (string) $this->status;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'business_plan_id' => $this->business_plan_id,
            'request_type' => $this->request_type,
            'subject' => $this->subject,
            'details' => $this->details,
            'status' => $status,
            'response_notes' => $this->response_notes,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'requester' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'barangay' => $this->user->entrepreneurProfile?->barangay,
            ]),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
            ] : null),
            'business_plan' => $this->whenLoaded('businessPlan', fn () => $this->businessPlan ? [
                'id' => $this->businessPlan->id,
                'title' => $this->businessPlan->title,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
