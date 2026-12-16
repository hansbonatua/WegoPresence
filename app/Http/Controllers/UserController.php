<?php

namespace App\Http\Controllers;

use App\Exceptions\UserRegistrationException;
use App\Http\Requests\RejectUserRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use App\Services\RegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        private readonly RegistrationService $registrationService,
    ) {}

    /**
     * Display a paginated, searchable and sortable listing of users,
     * grouped by status tab. Admins and super admins see every user
     * regardless of office.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $user = $request->user();

        $status = in_array($request->input('status'), ['pending', 'active', 'rejected'], true)
            ? $request->input('status')
            : 'active';

        $sort = in_array($request->input('sort'), ['nip', 'name', 'join_date'], true)
            ? $request->input('sort')
            : 'name';

        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $users = User::query()
            ->with(['role:id,name', 'office:id,office_code,office_name', 'approvedBy:id,name'])
            ->where('status', $status)
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->trim();

                $query->where(function ($query) use ($search) {
                    $query->where('nip', 'ilike', "%{$search}%")
                        ->orWhere('name', 'ilike', "%{$search}%")
                        ->orWhere('email', 'ilike', "%{$search}%");
                });
            })
            ->orderBy($sort, $direction)
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('users/index', [
            'users' => $users,
            'filters' => [
                'search' => $request->input('search', ''),
                'sort' => $sort,
                'direction' => $direction,
                'status' => $status,
            ],
            'counts' => [
                'active' => User::query()->where('status', 'active')->count(),
                'pending' => User::query()->where('status', 'pending')->count(),
                'rejected' => User::query()->where('status', 'rejected')->count(),
            ],
            'can' => [
                'review' => $user->isSuperAdmin() || $user->isAdmin(),
            ],
        ]);
    }

    /**
     * Show the details of a single user, including pending registrations.
     */
    public function show(Request $request, User $user): Response
    {
        $this->authorize('view', $user);

        return Inertia::render('users/show', [
            'user' => $user->load(['role:id,name', 'office:id,office_code,office_name', 'approvedBy:id,name']),
            'can' => [
                'activate' => $user->isPending() && $request->user()->can('activate', $user),
                'reject' => $user->isPending() && $request->user()->can('reject', $user),
                'update' => $request->user()->can('update', $user),
            ],
        ]);
    }

    /**
     * Show the form for creating a new user.
     */
    public function create(): Response
    {
        $this->authorize('create', User::class);

        return Inertia::render('users/create', [
            'roles' => $this->assignableRoles(),
            'offices' => Office::orderBy('office_name')->get(['id', 'office_code', 'office_name']),
            'supervisors' => $this->supervisors(),
            'leave_balance' => null,
        ]);
    }

    /**
     * Store a newly created user.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $data = $request->validated();

        $user = User::create($this->withoutLeaveQuota($data));

        $this->syncLeaveBalance($user, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User created.')]);

        return to_route('users.index');
    }

    /**
     * Show the form for editing the specified user.
     */
    public function edit(User $user): Response
    {
        $this->authorize('update', $user);

        return Inertia::render('users/edit', [
            'user' => $user->load(['role:id,name', 'office:id,office_code,office_name']),
            'roles' => $this->assignableRoles(),
            'offices' => Office::orderBy('office_name')->get(['id', 'office_code', 'office_name']),
            'supervisors' => $this->supervisors(),
            'leave_balance' => $this->leaveBalance($user),
        ]);
    }

    /**
     * Update the specified user.
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $data = $request->validated();

        if (empty($data['password'])) {
            unset($data['password'], $data['password_confirmation']);
        }

        $user->update($this->withoutLeaveQuota($data));

        $this->applyLeaveBalanceDelta($user, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User updated.')]);

        return to_route('users.index');
    }

    /**
     * Soft delete the specified user.
     */
    public function destroy(User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User deleted.')]);

        return to_route('users.index');
    }

    /**
     * Activate a pending registration, generating the user's NIP.
     */
    public function activate(Request $request, User $user): RedirectResponse
    {
        $this->authorize('activate', $user);

        try {
            $this->registrationService->activate($user, $request->user());
        } catch (UserRegistrationException $e) {
            return back()->with('error', $e->getMessage());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Registration activated. The user can now sign in with their NIP.')]);

        return back();
    }

    /**
     * Reject a pending registration, recording the reason.
     */
    public function reject(RejectUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('reject', $user);

        try {
            $this->registrationService->reject($user, $request->user(), $request->validated()['rejected_reason']);
        } catch (UserRegistrationException $e) {
            return back()->with('error', $e->getMessage());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Registration rejected.')]);

        return back();
    }

    /**
     * Remove the leave quota fields from the user payload. They are stored
     * on the leave balances table, not on the users table.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutLeaveQuota(array $data): array
    {
        unset($data['carry_over_days'], $data['annual_quota_days']);

        return $data;
    }

    /**
     * Store the leave quota entered by HRD for the current year.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncLeaveBalance(User $user, array $data): void
    {
        if (! array_key_exists('carry_over_days', $data) && ! array_key_exists('annual_quota_days', $data)) {
            return;
        }

        $carryOver = (int) ($data['carry_over_days'] ?? 0);
        $annualQuota = (int) ($data['annual_quota_days'] ?? 0);

        $user->leaveBalances()->updateOrCreate(
            ['year' => (int) date('Y')],
            [
                'carry_over_days' => $carryOver,
                'annual_quota_days' => $annualQuota,
                'carry_over_remaining' => $carryOver,
                'annual_remaining' => $annualQuota,
            ],
        );
    }

    /**
     * Apply the quota change as a delta. Only the difference between the
     * old and the new entitlement is added to the remaining balance, so a
     * saved profile never gives back days that were already used.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyLeaveBalanceDelta(User $user, array $data): void
    {
        $hasCarryOver = array_key_exists('carry_over_days', $data);
        $hasAnnualQuota = array_key_exists('annual_quota_days', $data);

        if (! $hasCarryOver && ! $hasAnnualQuota) {
            return;
        }

        $balance = $user->leaveBalances()
            ->where('year', (int) date('Y'))
            ->first();

        if ($balance === null) {
            $this->syncLeaveBalance($user, $data);

            return;
        }

        $carryOver = $hasCarryOver
            ? (int) $data['carry_over_days']
            : $balance->carry_over_days;
        $annualQuota = $hasAnnualQuota
            ? (int) $data['annual_quota_days']
            : $balance->annual_quota_days;

        $deltaCarryOver = $carryOver - $balance->carry_over_days;
        $deltaQuota = $annualQuota - $balance->annual_quota_days;

        $balance->update([
            'carry_over_days' => $carryOver,
            'annual_quota_days' => $annualQuota,
            'carry_over_remaining' => max(0, $balance->carry_over_remaining + $deltaCarryOver),
            'annual_remaining' => max(0, $balance->annual_remaining + $deltaQuota),
        ]);
    }

    /**
     * The leave balance of a user for the current year, shaped for the form.
     *
     * @return array{carry_over_days: int, annual_quota_days: int, carry_over_remaining: int, annual_remaining: int}|null
     */
    private function leaveBalance(User $user): ?array
    {
        $balance = $user->leaveBalances()
            ->where('year', (int) date('Y'))
            ->first();

        if ($balance === null) {
            return null;
        }

        return [
            'carry_over_days' => $balance->carry_over_days,
            'annual_quota_days' => $balance->annual_quota_days,
            'carry_over_remaining' => $balance->carry_over_remaining,
            'annual_remaining' => $balance->annual_remaining,
        ];
    }

    /**
     * Users that can be assigned as a direct supervisor (leader).
     */
    private function supervisors(): Collection
    {
        return User::query()
            ->whereHas('role', fn ($query) => $query->whereIn('name', ['manager', 'hrd']))
            ->orderBy('name')
            ->get(['id', 'name', 'nip']);
    }

    /**
     * The roles the authenticated user is allowed to assign. Super admins
     * can assign every role; HRD users can assign every role except super
     * admin; other users cannot assign any role. This list must stay in
     * sync with the FormRequests that validate `role_id`.
     */
    private function assignableRoles(): Collection
    {
        $user = auth()->user();

        if ($user->isSuperAdmin()) {
            return Role::orderBy('name')->get(['id', 'name']);
        }

        if ($user->isAdmin()) {
            return Role::whereIn('name', ['user', 'manager', 'hrd', 'director', 'admin'])
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        return Role::where('name', 'user')->orderBy('name')->get(['id', 'name']);
    }
}
