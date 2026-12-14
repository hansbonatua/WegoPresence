<?php

namespace App\Services;

use App\Events\ApprovalRequestSubmitted;
use App\Exceptions\LeaveException;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\WorkingDayCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public function __construct(
        private readonly WorkingDayCalculator $workingDayCalculator,
        private readonly LeaveQuotaService $leaveQuotaService,
    ) {}

    /**
     * Create a leave request for a user. The owner, the status and the
     * first approval stage are always determined by the server.
     *
     * @param  array{start_date: string, end_date: string, reason: string}  $data
     */
    public function create(User $user, array $data): LeaveRequest
    {
        if ($user->status !== 'active') {
            throw new LeaveException('Your account is not active.');
        }

        if ($this->datesAreInvalid($data['start_date'], $data['end_date'])) {
            throw new LeaveException('The end date must be after or equal to the start date.');
        }

        $workingDays = $this->workingDayCalculator->calculate($data['start_date'], $data['end_date']);

        $balance = $this->leaveQuotaService->getBalance($user);

        if ($workingDays > $balance['grand_total']) {
            throw ValidationException::withMessages([
                'end_date' => 'Sisa cuti tidak mencukupi',
            ]);
        }

        $leave = LeaveRequest::query()->create([
            'user_id' => $user->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'working_days' => $workingDays,
            'reason' => $data['reason'],
            'status' => 'pending',
            'current_stage' => $this->initialStage($user),
        ]);

        event(new ApprovalRequestSubmitted($leave, $user));

        return $leave;
    }

    /**
     * Cancel a pending or approved leave request. An approved request
     * already used quota, so the exact amounts are returned.
     *
     * @throws LeaveException When the leave request can no longer be cancelled.
     */
    public function cancel(User $user, LeaveRequest $leave): LeaveRequest
    {
        $this->assertCancellable($leave);

        if ($leave->status === 'approved') {
            DB::transaction(function () use ($user, $leave): void {
                $leave->update(['status' => 'cancelled']);

                $this->leaveQuotaService->refund($user, $leave);
            });

            return $leave->refresh();
        }

        $leave->update(['status' => 'cancelled']);

        return $leave->refresh();
    }

    /**
     * Approve the leave request at its current stage and move it to the
     * next stage owned by the requester's role.
     *
     * @throws LeaveException When the leave request is not pending.
     */
    public function approve(User $user, LeaveRequest $leave, ?string $notes = null): LeaveRequest
    {
        $this->assertPending($leave);

        $stage = $leave->current_stage;

        [$status, $nextStage] = $this->nextState($leave, $stage);

        $leave->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $stage),
            'action' => 'approved',
            'notes' => $notes,
        ]);

        $leave->update([
            'status' => $status,
            'current_stage' => $nextStage,
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        // The quota is only taken when the request reaches its final
        // approval; earlier stages leave the balance untouched.
        if ($status === 'approved') {
            $this->leaveQuotaService->deductFifo(
                $leave->user,
                $leave,
                (int) $leave->working_days,
            );
        }

        return $leave->refresh();
    }

    /**
     * Reject the leave request at its current stage. The request returns
     * to the requester as `revision`, keeping the rejecting stage.
     *
     * @throws LeaveException When the leave request is not pending.
     */
    public function reject(User $user, LeaveRequest $leave, ?string $notes = null): LeaveRequest
    {
        $this->assertPending($leave);

        $leave->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $leave->current_stage),
            'action' => 'rejected',
            'notes' => $notes,
        ]);

        $leave->update([
            'status' => 'revision',
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $leave->refresh();
    }

    /**
     * Paginate leave requests. The listing is split into two views:
     * `my_requests` shows only the requester's own submissions, while
     * `my_approvals` shows pending requests waiting at a stage the user
     * handles and that the user does not own.
     *
     * @param  array{search?: string|null, status?: string|null, view?: string|null}  $filters
     */
    public function paginate(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = LeaveRequest::query()
            ->with([
                'user:id,name,nip',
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
                $query->where('reason', 'ilike', "%{$search}%")
                    ->orWhereHas('user', function ($query) use ($search) {
                        $query->where('name', 'ilike', "%{$search}%")
                            ->orWhere('nip', 'ilike', "%{$search}%");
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
     * Apply the listing scope for the requested view. Requests never leave
     * the requester's own rows; approvals only expose pending requests that
     * are waiting at a stage the user is allowed to approve.
     *
     * @param  Builder<LeaveRequest>  $query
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
     * The first stage a new request enters, based on the requester's role.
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
    private function nextState(LeaveRequest $leave, ?string $stage): array
    {
        if ($stage === 'manager') {
            return ['pending', 'hrd'];
        }

        if ($stage === 'hrd' && $leave->user?->isManager()) {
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
     * @throws LeaveException
     */
    private function assertPending(LeaveRequest $leave): void
    {
        if ($leave->status !== 'pending') {
            throw new LeaveException('Only pending leave requests can be modified.');
        }
    }

    /**
     * @throws LeaveException
     */
    private function assertCancellable(LeaveRequest $leave): void
    {
        if (! in_array($leave->status, ['pending', 'approved'], true)) {
            throw new LeaveException('Only pending or approved leave requests can be cancelled.');
        }
    }

    private function datesAreInvalid(string $startDate, string $endDate): bool
    {
        return $endDate < $startDate;
    }

    private function isValidStatus(string $status): bool
    {
        return in_array($status, ['pending', 'approved', 'rejected', 'cancelled', 'revision'], true);
    }
}
