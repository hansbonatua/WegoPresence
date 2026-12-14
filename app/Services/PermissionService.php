<?php

namespace App\Services;

use App\Events\ApprovalRequestSubmitted;
use App\Exceptions\PermissionException;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class PermissionService
{
    /**
     * Create a permission request for a user. The owner, the status and
     * the first approval stage are always determined by the server.
     *
     * @param  array{type: string, start_date: string, reason: string}  $data
     */
    public function create(User $user, array $data): Permission
    {
        if ($user->status !== 'active') {
            throw new PermissionException('Your account is not active.');
        }

        $permission = Permission::query()->create([
            'user_id' => $user->id,
            'type' => $data['type'],
            'start_date' => $data['start_date'],
            'reason' => $data['reason'],
            'status' => 'pending',
            'current_stage' => $this->initialStage($user),
        ]);

        event(new ApprovalRequestSubmitted($permission, $user));

        return $permission;
    }

    /**
     * Cancel a pending permission request.
     *
     * @throws PermissionException When the permission is not pending.
     */
    public function cancel(User $user, Permission $permission): Permission
    {
        $this->assertPending($permission);

        $permission->update(['status' => 'cancelled']);

        return $permission->refresh();
    }

    /**
     * Approve the permission at its current stage and move it to the
     * next stage owned by the requester's role.
     *
     * @throws PermissionException When the permission is not pending.
     */
    public function approve(User $user, Permission $permission, ?string $notes = null): Permission
    {
        $this->assertPending($permission);

        $stage = $permission->current_stage;

        [$status, $nextStage] = $this->nextState($permission, $stage);

        $permission->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $stage),
            'action' => 'approved',
            'notes' => $notes,
        ]);

        $permission->update([
            'status' => $status,
            'current_stage' => $nextStage,
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $permission->refresh();
    }

    /**
     * Reject the permission at its current stage. The request returns
     * to the requester as `revision`, keeping the rejecting stage.
     *
     * @throws PermissionException When the permission is not pending.
     */
    public function reject(User $user, Permission $permission, ?string $notes = null): Permission
    {
        $this->assertPending($permission);

        $permission->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $permission->current_stage),
            'action' => 'rejected',
            'notes' => $notes,
        ]);

        $permission->update([
            'status' => 'revision',
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $permission->refresh();
    }

    /**
     * Paginate permission requests. The listing is split into two views:
     * `my_requests` shows only the requester's own submissions, while
     * `my_approvals` shows pending requests waiting at a stage the user
     * handles and that the user does not own.
     *
     * @param  array{search?: string|null, status?: string|null, view?: string|null}  $filters
     */
    public function paginate(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Permission::query()
            ->with([
                'user:id,name',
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
                        $query->where('name', 'ilike', "%{$search}%");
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
     * @param  Builder<Permission>  $query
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
    private function nextState(Permission $permission, ?string $stage): array
    {
        if ($stage === 'manager') {
            return ['pending', 'hrd'];
        }

        if ($stage === 'hrd' && $permission->user?->isManager()) {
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
     * @throws PermissionException
     */
    private function assertPending(Permission $permission): void
    {
        if ($permission->status !== 'pending') {
            throw new PermissionException('Only pending permissions can be modified.');
        }
    }

    private function isValidStatus(string $status): bool
    {
        return in_array($status, ['pending', 'approved', 'rejected', 'cancelled', 'revision'], true);
    }
}
