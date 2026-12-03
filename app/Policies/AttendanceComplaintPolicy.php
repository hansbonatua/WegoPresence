<?php

namespace App\Policies;

use App\Models\AttendanceComplaint;
use App\Models\User;

class AttendanceComplaintPolicy
{
    /**
     * Determine whether the user can view the complaint listing.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the complaint.
     */
    public function view(User $user, AttendanceComplaint $complaint): bool
    {
        return $user->isSuperAdmin()
            || $user->isHrd()
            || $complaint->user_id === $user->id
            || ($user->isManager() && $complaint->user?->supervisor_id === $user->id)
            || ($user->isDirector() && $complaint->current_stage === 'director');
    }

    /**
     * Determine whether the user can create complaints.
     */
    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    /**
     * Determine whether the user can cancel the complaint.
     */
    public function cancel(User $user, AttendanceComplaint $complaint): bool
    {
        return $complaint->user_id === $user->id && $complaint->status === 'pending';
    }

    /**
     * Determine whether the user can approve the complaint. The owner of
     * the complaint can never approve it, even when their role owns the
     * current stage.
     */
    public function approve(User $user, AttendanceComplaint $complaint): bool
    {
        return $complaint->status === 'pending'
            && $complaint->user_id !== $user->id
            && $this->handlesStage($user, $complaint->current_stage);
    }

    /**
     * Determine whether the user can reject the complaint.
     */
    public function reject(User $user, AttendanceComplaint $complaint): bool
    {
        return $this->approve($user, $complaint);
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
