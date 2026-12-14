<?php

namespace App\Services;

use App\Events\ApprovalRequestSubmitted;
use App\Exceptions\AttendanceComplaintException;
use App\Models\Attendance;
use App\Models\AttendanceComplaint;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AttendanceComplaintService
{
    /**
     * Create a complaint for one of the user's own attendance records.
     * The owner, the status and the first approval stage are always
     * determined by the server.
     *
     * @param  array{attendance_id: int|string, complaint_reason: string}  $data
     *
     * @throws AttendanceComplaintException When the account is inactive,
     *                                      the attendance does not belong
     *                                      to the user, or the user already
     *                                      has a pending complaint for the
     *                                      same attendance record.
     */
    public function create(User $user, array $data): AttendanceComplaint
    {
        if ($user->status !== 'active') {
            throw new AttendanceComplaintException('Your account is not active.');
        }

        $attendance = Attendance::query()->find((int) $data['attendance_id']);

        if ($attendance === null || $attendance->user_id !== $user->id) {
            throw new AttendanceComplaintException('You can only complain about your own attendance records.');
        }

        $duplicateExists = AttendanceComplaint::query()
            ->where('attendance_id', $attendance->id)
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->exists();

        if ($duplicateExists) {
            throw new AttendanceComplaintException('You already submitted a complaint for this attendance record.');
        }

        $complaint = AttendanceComplaint::query()->create([
            'attendance_id' => $attendance->id,
            'user_id' => $user->id,
            'complaint_reason' => $data['complaint_reason'],
            'status' => 'pending',
            'current_stage' => $this->initialStage($user),
        ]);

        event(new ApprovalRequestSubmitted($complaint, $user));

        return $complaint;
    }

    /**
     * Cancel a pending complaint by removing it.
     *
     * @throws AttendanceComplaintException When the complaint is not pending.
     */
    public function cancel(User $user, AttendanceComplaint $complaint): void
    {
        $this->assertPending($complaint);

        $complaint->delete();
    }

    /**
     * Approve the complaint at its current stage and move it to the
     * next stage owned by the requester's role.
     *
     * @throws AttendanceComplaintException When the complaint is not pending.
     */
    public function approve(User $user, AttendanceComplaint $complaint, ?string $notes = null): AttendanceComplaint
    {
        $this->assertPending($complaint);

        $stage = $complaint->current_stage;

        [$status, $nextStage] = $this->nextState($complaint, $stage);

        $complaint->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $stage),
            'action' => 'approved',
            'notes' => $notes,
        ]);

        $complaint->update([
            'status' => $status,
            'current_stage' => $nextStage,
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $complaint->refresh();
    }

    /**
     * Reject the complaint at its current stage. The request returns
     * to the requester as `revision`, keeping the rejecting stage.
     *
     * @throws AttendanceComplaintException When the complaint is not pending.
     */
    public function reject(User $user, AttendanceComplaint $complaint, ?string $notes = null): AttendanceComplaint
    {
        $this->assertPending($complaint);

        $complaint->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $complaint->current_stage),
            'action' => 'rejected',
            'notes' => $notes,
        ]);

        $complaint->update([
            'status' => 'revision',
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $complaint->refresh();
    }

    /**
     * Paginate complaints. The listing is split into two views:
     * `my_requests` shows only the requester's own submissions, while
     * `my_approvals` shows pending requests waiting at a stage the user
     * handles and that the user does not own.
     *
     * @param  array{search?: string|null, status?: string|null, view?: string|null}  $filters
     */
    public function paginate(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = AttendanceComplaint::query()
            ->with([
                'user:id,nip,name,office_id',
                'user.office:id,office_code,office_name,city',
                'attendance:id,user_id,attendance_date,check_in_time,check_out_time,attendance_status',
                'approver:id,name',
                'approvalHistories' => fn ($query) => $query
                    ->with('actor:id,name')
                    ->orderBy('id'),
            ])
            ->latest();

        $this->applyViewScope($query, $user, $filters['view'] ?? 'my_requests');

        $search = $filters['search'] ?? null;

        if (filled($search)) {
            $query->where(function ($query) use ($search) {
                $query->whereRaw('lower(complaint_reason) like ?', ['%'.mb_strtolower($search).'%'])
                    ->orWhereHas('user', function ($query) use ($search) {
                        $query->whereRaw('lower(name) like ?', ['%'.mb_strtolower($search).'%'])
                            ->orWhereRaw('lower(nip) like ?', ['%'.mb_strtolower($search).'%']);
                    });
            });
        }

        $status = $filters['status'] ?? null;

        if (filled($status) && $this->isValidStatus($status)) {
            $query->where('status', $status);
        }

        return $query->paginate(10)->withQueryString();
    }

    /**
     * The attendance records the user may attach a complaint to.
     *
     * @return Collection<int, array{id: int, attendance_date: string, check_in_time: string|null, check_out_time: string|null, attendance_status: string|null}>
     */
    public function attendancesFor(User $user): Collection
    {
        return Attendance::query()
            ->where('user_id', $user->id)
            ->latest('attendance_date')
            ->limit(50)
            ->get()
            ->map(fn (Attendance $attendance): array => [
                'id' => $attendance->id,
                'attendance_date' => $attendance->attendance_date->format('Y-m-d'),
                'check_in_time' => $attendance->check_in_time?->format('H:i'),
                'check_out_time' => $attendance->check_out_time?->format('H:i'),
                'attendance_status' => $attendance->attendance_status,
            ]);
    }

    /**
     * Apply the listing scope for the requested view. Requests never leave
     * the requester's own rows; approvals only expose pending requests that
     * are waiting at a stage the user is allowed to approve.
     *
     * @param  Builder<AttendanceComplaint>  $query
     */
    private function applyViewScope(Builder $query, User $user, string $view): void
    {
        if ($view !== 'my_approvals') {
            $query->where('user_id', $user->id);

            return;
        }

        $query->where('status', 'pending')
            ->where('user_id', '!=', $user->id);

        // Managers only handle requests from their own team.
        if ($user->isManager()) {
            $query->whereHas('user', function ($query) use ($user) {
                $query->where('supervisor_id', $user->id);
            });
        }

        $stages = $this->stageForRole($user);

        if (is_array($stages)) {
            $query->whereIn('current_stage', $stages);
        } elseif ($stages) {
            $query->where('current_stage', $stages);
        } else {
            $query->whereRaw('1 = 0');
        }
    }

    /**
     * The approval stage(s) a role can act on. A user without an approval
     * role has none.
     *
     * @return array<int, string>|string|null
     */
    private function stageForRole(User $user): array|string|null
    {
        return match (true) {
            $user->isSuperAdmin() => ['manager', 'hrd', 'director'],
            $user->isManager() => 'manager',
            $user->isHrd() => 'hrd',
            $user->isDirector() => 'director',
            default => null,
        };
    }

    /**
     * The first stage a new complaint enters, based on the requester's role.
     */
    private function initialStage(User $user): string
    {
        return match (true) {
            $user->isUser() => 'manager',
            $user->isManager() => 'hrd',
            default => 'director',
        };
    }

    /**
     * Resolve the status and next stage after an approval.
     *
     * @return array{0: string, 1: string|null}
     */
    private function nextState(AttendanceComplaint $complaint, ?string $stage): array
    {
        if ($stage === 'manager') {
            return ['pending', 'hrd'];
        }

        if ($stage === 'hrd' && $complaint->user?->isManager()) {
            return ['pending', 'director'];
        }

        return ['approved', null];
    }

    /**
     * Stage to record in the history. Legacy rows without a stage fall
     * back to the actor's own stage.
     */
    private function resolveStage(User $user, ?string $stage): string
    {
        if ($stage !== null) {
            return $stage;
        }

        return match (true) {
            $user->isManager() => 'manager',
            $user->isHrd() => 'hrd',
            $user->isDirector() => 'director',
            $user->isSuperAdmin() => 'super_admin',
            default => 'user',
        };
    }

    /**
     * @throws AttendanceComplaintException
     */
    private function assertPending(AttendanceComplaint $complaint): void
    {
        if ($complaint->status !== 'pending') {
            throw new AttendanceComplaintException('Only pending complaints can be modified.');
        }
    }

    private function isValidStatus(string $status): bool
    {
        return in_array($status, ['pending', 'approved', 'rejected', 'revision'], true);
    }
}
