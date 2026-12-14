<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;

class LeaveRequestPolicy
{
    /**
     * Determine whether the user can view the leave listing.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the leave request.
     */
    public function view(User $user, LeaveRequest $leave): bool
    {
        return $user->isSuperAdmin()
            || $user->isHrd()
            || $leave->user_id === $user->id
            || ($user->isManager() && $leave->user?->supervisor_id === $user->id)
            || ($user->isDirector() && $leave->current_stage === 'director');
    }

    /**
     * Determine whether the user can create leave requests.
     */
    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    /**
     * Determine whether the user can cancel the leave request. Approved
     * requests can be cancelled too; the used quota is returned.
     */
    public function cancel(User $user, LeaveRequest $leave): bool
    {
        return $leave->user_id === $user->id
            && in_array($leave->status, ['pending', 'approved'], true);
    }

    /**
     * Determine whether the user can approve the leave request.
     */
    public function approve(User $user, LeaveRequest $leave): bool
    {
        return $leave->status === 'pending'
            && $leave->user_id !== $user->id
            && $this->handlesStage($user, $leave->current_stage);
    }

    /**
     * Determine whether the user can reject the leave request.
     */
    public function reject(User $user, LeaveRequest $leave): bool
    {
        return $this->approve($user, $leave);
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
