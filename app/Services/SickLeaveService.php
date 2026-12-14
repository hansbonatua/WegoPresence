<?php

namespace App\Services;

use App\Events\ApprovalRequestSubmitted;
use App\Exceptions\SickLeaveException;
use App\Models\SickLeave;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class SickLeaveService
{
    /**
     * Create a sick leave for a user. The owner, the status and the
     * first approval stage are always determined by the server.
     *
     * @param  array{start_date: string, end_date: string, reason: string}  $data
     */
    public function create(User $user, array $data): SickLeave
    {
        if ($user->status !== 'active') {
            throw new SickLeaveException('Your account is not active.');
        }

        if ($this->datesAreInvalid($data['start_date'], $data['end_date'])) {
            throw new SickLeaveException('The end date must be after or equal to the start date.');
        }

        $sickLeave = SickLeave::query()->create([
            'user_id' => $user->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'reason' => $data['reason'],
            'status' => 'pending',
            'current_stage' => $this->initialStage($user),
        ]);

        event(new ApprovalRequestSubmitted($sickLeave, $user));

        return $sickLeave;
    }

    /**
     * Cancel a pending sick leave.
     *
     * @throws SickLeaveException When the sick leave is not pending.
     */
    public function cancel(User $user, SickLeave $sickLeave): SickLeave
    {
        $this->assertPending($sickLeave);

        $sickLeave->update(['status' => 'cancelled']);

        return $sickLeave->refresh();
    }

    /**
     * Approve the sick leave at its current stage and move it to the
     * next stage owned by the requester's role.
     *
     * @throws SickLeaveException When the sick leave is not pending.
     */
    public function approve(User $user, SickLeave $sickLeave, ?string $notes = null): SickLeave
    {
        $this->assertPending($sickLeave);

        $stage = $sickLeave->current_stage;

        [$status, $nextStage] = $this->nextState($sickLeave, $stage);

        $sickLeave->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $stage),
            'action' => 'approved',
            'notes' => $notes,
        ]);

        $sickLeave->update([
            'status' => $status,
            'current_stage' => $nextStage,
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $sickLeave->refresh();
    }

    /**
     * Reject the sick leave at its current stage. The request returns
     * to the requester as `revision`, keeping the rejecting stage.
     *
     * @throws SickLeaveException When the sick leave is not pending.
     */
    public function reject(User $user, SickLeave $sickLeave, ?string $notes = null): SickLeave
    {
        $this->assertPending($sickLeave);

        $sickLeave->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $sickLeave->current_stage),
            'action' => 'rejected',
            'notes' => $notes,
        ]);

        $sickLeave->update([
            'status' => 'revision',
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $sickLeave->refresh();
    }

    /**
     * Paginate sick leaves. The listing is split into two views:
     * `my_requests` shows only the requester's own submissions, while
     * `my_approvals` shows pending requests waiting at a stage the user
     * handles and that the user does not own.
     *
     * @param  array{search?: string|null, status?: string|null, view?: string|null}  $filters
     */
    public function paginate(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = SickLeave::query()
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
                $query->whereRaw('lower(reason) like ?', ['%'.mb_strtolower($search).'%'])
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
     * Apply the listing scope for the requested view. Requests never leave
     * the requester's own rows; approvals only expose pending requests that
     * are waiting at a stage the user is allowed to approve.
     *
     * @param  Builder<SickLeave>  $query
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
    private function nextState(SickLeave $sickLeave, ?string $stage): array
    {
        if ($stage === 'manager') {
            return ['pending', 'hrd'];
        }

        if ($stage === 'hrd' && $sickLeave->user?->isManager()) {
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
     * @throws SickLeaveException
     */
    private function assertPending(SickLeave $sickLeave): void
    {
        if ($sickLeave->status !== 'pending') {
            throw new SickLeaveException('Only pending sick leaves can be modified.');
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
