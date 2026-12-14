<?php

namespace App\Services;

use App\Events\ApprovalRequestSubmitted;
use App\Exceptions\BusinessTripException;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class BusinessTripService
{
    /** @param  array{start_date: string, end_date: string, destination: string, purpose: string, notes?: string|null, attachment?: string|null}  $data */
    public function create(User $user, array $data): BusinessTrip
    {
        if ($user->status !== 'active') {
            throw new BusinessTripException('Your account is not active.');
        }

        if ($this->datesAreInvalid($data['start_date'], $data['end_date'])) {
            throw new BusinessTripException('The end date must be after or equal to the start date.');
        }

        if ($this->hasOverlappingTrip($user->id, $data['start_date'], $data['end_date'])) {
            throw new BusinessTripException('You have an overlapping business trip within the selected date range.');
        }

        $businessTrip = BusinessTrip::query()->create([
            'user_id' => $user->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'destination' => $data['destination'],
            'purpose' => $data['purpose'],
            'notes' => $data['notes'] ?? null,
            'attachment' => $data['attachment'] ?? null,
            'status' => 'pending',
            'current_stage' => $this->initialStage($user),
        ]);

        event(new ApprovalRequestSubmitted($businessTrip, $user));

        return $businessTrip;
    }

    public function cancel(User $user, BusinessTrip $businessTrip): BusinessTrip
    {
        $this->assertPending($businessTrip);
        $businessTrip->update(['status' => 'cancelled']);

        return $businessTrip->refresh();
    }

    /**
     * Approve the business trip at its current stage and move it to the
     * next stage owned by the requester's role.
     */
    public function approve(User $user, BusinessTrip $businessTrip, ?string $notes = null): BusinessTrip
    {
        $this->assertPending($businessTrip);

        $stage = $businessTrip->current_stage;

        [$status, $nextStage] = $this->nextState($businessTrip, $stage);

        $businessTrip->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $stage),
            'action' => 'approved',
            'notes' => $notes,
        ]);

        $businessTrip->update([
            'status' => $status,
            'current_stage' => $nextStage,
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $businessTrip->refresh();
    }

    /**
     * Reject the business trip at its current stage. The request returns
     * to the requester as `revision`, keeping the rejecting stage.
     */
    public function reject(User $user, BusinessTrip $businessTrip, ?string $notes = null): BusinessTrip
    {
        $this->assertPending($businessTrip);

        $businessTrip->approvalHistories()->create([
            'actor_id' => $user->id,
            'stage' => $this->resolveStage($user, $businessTrip->current_stage),
            'action' => 'rejected',
            'notes' => $notes,
        ]);

        $businessTrip->update([
            'status' => 'revision',
            'approved_by' => $user->id,
            'approval_notes' => $notes,
        ]);

        return $businessTrip->refresh();
    }

    /**
     * Paginate business trips. The listing is split into two views:
     * `my_requests` shows only the requester's own submissions, while
     * `my_approvals` shows pending requests waiting at a stage the user
     * handles and that the user does not own.
     *
     * @param  array{search?: string|null, status?: string|null, view?: string|null}  $filters
     */
    public function paginate(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = BusinessTrip::query()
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
                $query->where('destination', 'ilike', "%{$search}%")
                    ->orWhere('purpose', 'ilike', "%{$search}%")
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
     * @param  Builder<BusinessTrip>  $query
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
    private function nextState(BusinessTrip $businessTrip, ?string $stage): array
    {
        if ($stage === 'manager') {
            return ['pending', 'hrd'];
        }

        if ($stage === 'hrd' && $businessTrip->user?->isManager()) {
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

    private function assertPending(BusinessTrip $businessTrip): void
    {
        if ($businessTrip->status !== 'pending') {
            throw new BusinessTripException('Only pending business trips can be modified.');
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

    /**
     * Check if the user has an overlapping active business trip.
     * Overlap: existing trip with status pending or approved whose date
     * range overlaps with the new range.
     */
    private function hasOverlappingTrip(int $userId, string $startDate, string $endDate): bool
    {
        return BusinessTrip::query()
            ->where('user_id', $userId)
            ->whereIn('status', ['pending', 'approved'])
            ->where(function ($query) use ($startDate, $endDate) {
                $query->whereBetween('start_date', [$startDate, $endDate])
                    ->orWhereBetween('end_date', [$startDate, $endDate])
                    ->orWhere(function ($query) use ($startDate, $endDate) {
                        $query->where('start_date', '<=', $startDate)
                            ->where('end_date', '>=', $endDate);
                    });
            })
            ->exists();
    }
}
