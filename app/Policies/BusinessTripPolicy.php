<?php

namespace App\Policies;

use App\Models\BusinessTrip;
use App\Models\User;

class BusinessTripPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, BusinessTrip $businessTrip): bool
    {
        return $user->isSuperAdmin()
            || $user->isHrd()
            || $businessTrip->user_id === $user->id
            || ($user->isManager() && $businessTrip->user?->supervisor_id === $user->id)
            || ($user->isDirector() && $businessTrip->current_stage === 'director');
    }

    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    public function cancel(User $user, BusinessTrip $businessTrip): bool
    {
        return $businessTrip->user_id === $user->id && $businessTrip->status === 'pending';
    }

    public function approve(User $user, BusinessTrip $businessTrip): bool
    {
        return $businessTrip->status === 'pending'
            && $businessTrip->user_id !== $user->id
            && $this->handlesStage($user, $businessTrip->current_stage);
    }

    public function reject(User $user, BusinessTrip $businessTrip): bool
    {
        return $this->approve($user, $businessTrip);
    }

    /**
     * The role that owns the given stage. Super admins may act on any stage.
     */
    private function handlesStage(User $user, ?string $stage): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return match ($stage) {
            'manager' => $user->isManager(),
            'hrd' => $user->isHrd(),
            'director' => $user->isDirector(),
            default => false,
        };
    }
}
