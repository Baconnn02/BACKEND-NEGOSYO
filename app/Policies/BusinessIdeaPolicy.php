<?php

namespace App\Policies;

use App\Enums\IdeaStatus;
use App\Models\BusinessIdea;
use App\Models\User;

class BusinessIdeaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, BusinessIdea $idea): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($idea->user_id === $user->id) {
            return true;
        }

        if ($user->isMunicipalPersonnel()) {
            return $idea->status !== IdeaStatus::Draft;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isEntrepreneur() || $user->isAdmin();
    }

    public function update(User $user, BusinessIdea $idea): bool
    {
        return $user->isAdmin() || $idea->user_id === $user->id;
    }

    public function delete(User $user, BusinessIdea $idea): bool
    {
        return $user->isAdmin() || $idea->user_id === $user->id;
    }

    public function evaluate(User $user, BusinessIdea $idea): bool
    {
        return $user->isAdmin() || $idea->user_id === $user->id;
    }
}
