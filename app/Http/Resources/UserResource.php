<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $role = $this->role instanceof UserRole ? $this->role->value : (string) $this->role;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $role,
            'role_label' => $this->role instanceof UserRole ? $this->role->label() : ucfirst($role),
            'is_active' => (bool) $this->is_active,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'profile' => $this->whenLoaded('entrepreneurProfile', fn () => new EntrepreneurProfileResource($this->entrepreneurProfile)),
            'unread_notifications_count' => $this->when(isset($this->unread_notifications_count), fn () => (int) $this->unread_notifications_count),
        ];
    }
}
