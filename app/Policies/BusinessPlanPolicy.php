<?php

namespace App\Policies;

use App\Enums\PlanStatus;
use App\Models\BusinessPlan;
use App\Models\User;

class BusinessPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, BusinessPlan $plan): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($plan->user_id === $user->id) {
            return true;
        }

        if ($user->isMunicipalPersonnel()) {
            return $plan->status !== PlanStatus::Draft;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isEntrepreneur() || $user->isAdmin();
    }

    public function update(User $user, BusinessPlan $plan): bool
    {
        return $user->isAdmin() || $plan->user_id === $user->id;
    }

    public function delete(User $user, BusinessPlan $plan): bool
    {
        return $user->isAdmin() || $plan->user_id === $user->id;
    }

    public function exportPdf(User $user, BusinessPlan $plan): bool
    {
        return $this->view($user, $plan);
    }

    public function submitForGuidance(User $user, BusinessPlan $plan): bool
    {
        return $plan->user_id === $user->id;
    }

    public function review(User $user, BusinessPlan $plan): bool
    {
        return ($user->isMunicipalPersonnel() || $user->isAdmin())
            && $plan->status !== PlanStatus::Draft;
    }
}
