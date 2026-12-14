<?php

namespace Tests\Feature\Leave;

use App\Models\ApprovalHistory;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\LeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_their_own_leaves(): void
    {
        $user = $this->createUser('user');
        $this->createLeave($user, ['reason' => 'Annual leave']);

        $response = $this->actingAs($user)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('leaves/index')
            ->where('leaves.total', 1)
            ->has('leaves.data', 1, fn ($item) => $item
                ->where('reason', 'Annual leave')
                ->where('status', 'pending')
                ->etc()));
    }

    public function test_user_cannot_view_other_users_leave(): void
    {
        $owner = $this->createUser('user');
        $other = $this->createUser('user');
        $leave = $this->createLeave($owner, ['reason' => 'Secret leave reason']);

        Gate::forUser($other)->denies('view', $leave);

        $response = $this->actingAs($other)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('leaves.total', 0));
    }

    public function test_active_user_can_create_leave(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('leaves.store'), [
            'start_date' => today()->format('Y-m-d'),
            'end_date' => today()->addDay()->format('Y-m-d'),
            'reason' => 'Annual leave to recharge',
        ]);

        $response->assertRedirect(route('leaves.index'));

        $leave = LeaveRequest::query()->firstOrFail();

        $this->assertSame($user->id, $leave->user_id);
        $this->assertSame(today()->format('Y-m-d'), $leave->start_date->format('Y-m-d'));
        $this->assertSame(today()->addDay()->format('Y-m-d'), $leave->end_date->format('Y-m-d'));
        $this->assertSame('Annual leave to recharge', $leave->reason);
        $this->assertSame('pending', $leave->status);
        $this->assertSame('manager', $leave->current_stage);
    }

    public function test_user_id_from_request_is_ignored(): void
    {
        $user = $this->createUser('user');
        $target = $this->createUser('user');

        $this->actingAs($user)->post(
            route('leaves.store'),
            [...$this->validPayload(), 'user_id' => $target->id],
        );

        $this->assertSame($user->id, LeaveRequest::query()->firstOrFail()->user_id);
    }

    public function test_status_from_request_is_ignored_and_always_pending(): void
    {
        $user = $this->createUser('user');

        $this->actingAs($user)->post(
            route('leaves.store'),
            [...$this->validPayload(), 'status' => 'approved', 'approved_by' => 999, 'current_stage' => 'director'],
        );

        $leave = LeaveRequest::query()->firstOrFail();

        $this->assertSame('pending', $leave->status);
        $this->assertSame('manager', $leave->current_stage);
        $this->assertNull($leave->approved_by);
    }

    public function test_invalid_date_format_is_rejected(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('leaves.store'), [
            ...$this->validPayload(),
            'start_date' => 'not-a-date',
        ]);

        $response->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_end_date_before_start_date_is_rejected(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('leaves.store'), [
            ...$this->validPayload(),
            'end_date' => today()->subDay()->format('Y-m-d'),
        ]);

        $response->assertSessionHasErrors('end_date');
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_empty_reason_is_rejected(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('leaves.store'), [
            ...$this->validPayload(),
            'reason' => '',
        ]);

        $response->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_inactive_user_cannot_create_leave(): void
    {
        $user = $this->createUser('user', ['status' => 'pending']);

        $response = $this->actingAs($user)->post(
            route('leaves.store'),
            $this->validPayload(),
        );

        $response->assertForbidden();
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_user_can_cancel_their_pending_leave(): void
    {
        $user = $this->createUser('user');
        $leave = $this->createLeave($user);

        $response = $this->actingAs($user)->post(route('leaves.cancel', $leave));

        $response->assertRedirect();
        $this->assertSame('cancelled', $leave->fresh()->status);
    }

    public function test_user_can_cancel_an_approved_leave(): void
    {
        $user = $this->createUser('user');
        $leave = $this->createLeave($user, ['status' => 'approved']);

        $response = $this->actingAs($user)->post(route('leaves.cancel', $leave));

        $response->assertRedirect();
        $this->assertSame('cancelled', $leave->fresh()->status);
    }

    public function test_user_cannot_approve_leave(): void
    {
        $owner = $this->createUser('user');
        $user = $this->createUser('user');
        $leave = $this->createLeave($owner);

        $response = $this->actingAs($user)->post(route('leaves.approve', $leave));

        $response->assertForbidden();
        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertSame('manager', $leave->fresh()->current_stage);
    }

    public function test_user_cannot_reject_leave(): void
    {
        $owner = $this->createUser('user');
        $user = $this->createUser('user');
        $leave = $this->createLeave($owner);

        $response = $this->actingAs($user)->post(route('leaves.reject', $leave));

        $response->assertForbidden();
        $this->assertSame('pending', $leave->fresh()->status);
    }

    public function test_user_leave_flows_from_manager_to_hrd(): void
    {
        $employee = $this->createUser('user');
        $manager = $this->createUser('manager');
        $hrd = $this->createUser('hrd');

        $this->actingAs($employee)
            ->post(route('leaves.store'), $this->validPayload())
            ->assertRedirect();

        $leave = LeaveRequest::query()->firstOrFail();

        $this->assertSame('pending', $leave->status);
        $this->assertSame('manager', $leave->current_stage);

        $this->actingAs($manager)
            ->post(route('leaves.approve', $leave), ['approval_notes' => 'Approved by manager'])
            ->assertRedirect();

        $leave->refresh();

        $this->assertSame('pending', $leave->status);
        $this->assertSame('hrd', $leave->current_stage);
        $this->assertSame($manager->id, $leave->approved_by);
        $this->assertSame('Approved by manager', $leave->approval_notes);

        $this->actingAs($hrd)
            ->post(route('leaves.approve', $leave), ['approval_notes' => 'Approved by HRD'])
            ->assertRedirect();

        $leave->refresh();

        $this->assertSame('approved', $leave->status);
        $this->assertNull($leave->current_stage);
        $this->assertSame($hrd->id, $leave->approved_by);

        $histories = ApprovalHistory::query()
            ->where('approvable_type', LeaveRequest::class)
            ->where('approvable_id', $leave->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $histories);
        $this->assertSame(['manager', 'hrd'], $histories->pluck('stage')->all());
        $this->assertSame(['approved', 'approved'], $histories->pluck('action')->all());
        $this->assertSame([$manager->id, $hrd->id], $histories->pluck('actor_id')->all());
        $this->assertSame('Approved by manager', $histories->first()->notes);
    }

    public function test_manager_leave_flows_from_hrd_to_director(): void
    {
        $manager = $this->createUser('manager');
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('director');

        $this->actingAs($manager)
            ->post(route('leaves.store'), $this->validPayload())
            ->assertRedirect();

        $leave = LeaveRequest::query()->firstOrFail();

        $this->assertSame('pending', $leave->status);
        $this->assertSame('hrd', $leave->current_stage);

        $this->actingAs($hrd)
            ->post(route('leaves.approve', $leave))
            ->assertRedirect();

        $leave->refresh();

        $this->assertSame('pending', $leave->status);
        $this->assertSame('director', $leave->current_stage);
        $this->assertSame($hrd->id, $leave->approved_by);

        $this->actingAs($director)
            ->post(route('leaves.approve', $leave))
            ->assertRedirect();

        $leave->refresh();

        $this->assertSame('approved', $leave->status);
        $this->assertNull($leave->current_stage);
        $this->assertSame($director->id, $leave->approved_by);
        $this->assertSame(
            ['hrd', 'director'],
            ApprovalHistory::query()
                ->where('approvable_id', $leave->id)
                ->orderBy('id')
                ->pluck('stage')
                ->all(),
        );
    }

    public function test_hrd_leave_flows_directly_to_director(): void
    {
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('director');

        $this->actingAs($hrd)
            ->post(route('leaves.store'), $this->validPayload())
            ->assertRedirect();

        $leave = LeaveRequest::query()->firstOrFail();

        $this->assertSame('pending', $leave->status);
        $this->assertSame('director', $leave->current_stage);

        $this->actingAs($director)
            ->post(route('leaves.approve', $leave))
            ->assertRedirect();

        $leave->refresh();

        $this->assertSame('approved', $leave->status);
        $this->assertNull($leave->current_stage);
        $this->assertSame($director->id, $leave->approved_by);
    }

    public function test_manager_rejection_returns_request_to_revision(): void
    {
        $employee = $this->createUser('user');
        $manager = $this->createUser('manager');
        $leave = $this->createLeave($employee);

        $this->actingAs($manager)
            ->post(route('leaves.reject', $leave), ['approval_notes' => 'Missing documentation'])
            ->assertRedirect();

        $leave->refresh();

        $this->assertSame('revision', $leave->status);
        $this->assertSame('manager', $leave->current_stage);
        $this->assertSame($manager->id, $leave->approved_by);
        $this->assertSame('Missing documentation', $leave->approval_notes);

        $this->assertDatabaseHas('approval_histories', [
            'approvable_type' => LeaveRequest::class,
            'approvable_id' => $leave->id,
            'actor_id' => $manager->id,
            'stage' => 'manager',
            'action' => 'rejected',
            'notes' => 'Missing documentation',
        ]);
    }

    public function test_hrd_rejection_keeps_the_hrd_stage_for_a_manager_request(): void
    {
        $manager = $this->createUser('manager');
        $hrd = $this->createUser('hrd');
        $leave = $this->createLeave($manager, ['current_stage' => 'hrd']);

        $this->actingAs($hrd)
            ->post(route('leaves.reject', $leave))
            ->assertRedirect();

        $this->assertSame('revision', $leave->fresh()->status);
        $this->assertSame('hrd', $leave->fresh()->current_stage);
    }

    public function test_approver_cannot_handle_a_request_from_another_stage(): void
    {
        $employee = $this->createUser('user');
        $manager = $this->createUser('manager');
        $hrd = $this->createUser('hrd');
        $director = $this->createUser('director');

        $atManager = $this->createLeave($employee, ['current_stage' => 'manager']);
        $atHrd = $this->createLeave($employee, ['current_stage' => 'hrd']);
        $atDirector = $this->createLeave($manager, ['current_stage' => 'director']);

        $this->actingAs($hrd)->post(route('leaves.approve', $atManager))->assertForbidden();
        $this->actingAs($director)->post(route('leaves.approve', $atHrd))->assertForbidden();
        $this->actingAs($manager)->post(route('leaves.approve', $atDirector))->assertForbidden();

        $this->assertSame('manager', $atManager->fresh()->current_stage);
        $this->assertSame('hrd', $atHrd->fresh()->current_stage);
        $this->assertSame('director', $atDirector->fresh()->current_stage);
    }

    public function test_approver_cannot_approve_their_own_leave(): void
    {
        $director = $this->createUser('director');
        $leave = $this->createLeave($director, ['current_stage' => 'director']);

        $this->actingAs($director)
            ->post(route('leaves.approve', $leave))
            ->assertForbidden();

        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertSame('director', $leave->fresh()->current_stage);
        $this->assertDatabaseCount('approval_histories', 0);
    }

    public function test_hrd_can_view_pending_leaves_at_their_stage(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $leave = $this->createLeave($owner, ['reason' => 'HRD visible leave', 'current_stage' => 'hrd']);

        $response = $this->actingAs($hrd)->get(route('leaves.index', ['view' => 'my_approvals']));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('leaves.total', 1)
            ->has('leaves.data', 1, fn ($item) => $item
                ->where('id', $leave->id)
                ->where('reason', 'HRD visible leave')
                ->etc())
            ->where('can.manage', true));
    }

    public function test_employee_cannot_manage_leave_approvals(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->where('can.manage', false));
    }

    public function test_hrd_can_approve_a_user_request_at_the_hrd_stage(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $leave = $this->createLeave($owner, ['current_stage' => 'hrd']);

        $response = $this->actingAs($hrd)->post(
            route('leaves.approve', $leave),
            ['approval_notes' => 'Approved by HR'],
        );

        $response->assertRedirect();

        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame($hrd->id, $leave->fresh()->approved_by);
        $this->assertSame('Approved by HR', $leave->fresh()->approval_notes);
    }

    public function test_hrd_rejection_returns_request_to_revision(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $leave = $this->createLeave($owner, ['current_stage' => 'hrd']);

        $this->actingAs($hrd)
            ->post(route('leaves.reject', $leave), ['approval_notes' => 'Missing documentation'])
            ->assertRedirect();

        $this->assertSame('revision', $leave->fresh()->status);
        $this->assertSame($hrd->id, $leave->fresh()->approved_by);
        $this->assertSame('Missing documentation', $leave->fresh()->approval_notes);
    }

    public function test_approver_cannot_process_a_final_leave(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $approved = $this->createLeave($owner, ['status' => 'approved']);
        $rejected = $this->createLeave($owner, ['status' => 'rejected']);
        $cancelled = $this->createLeave($owner, ['status' => 'cancelled']);
        $revision = $this->createLeave($owner, ['status' => 'revision']);

        $this->actingAs($hrd)->post(route('leaves.approve', $approved))->assertForbidden();
        $this->actingAs($hrd)->post(route('leaves.reject', $rejected))->assertForbidden();
        $this->actingAs($hrd)->post(route('leaves.reject', $cancelled))->assertForbidden();
        $this->actingAs($hrd)->post(route('leaves.approve', $revision))->assertForbidden();

        $this->assertSame('approved', $approved->fresh()->status);
        $this->assertSame('rejected', $rejected->fresh()->status);
        $this->assertSame('cancelled', $cancelled->fresh()->status);
        $this->assertSame('revision', $revision->fresh()->status);
    }

    public function test_super_admin_can_approve_leave(): void
    {
        $owner = $this->createUser('user');
        $superAdmin = $this->createUser('super_admin');
        $leave = $this->createLeave($owner, ['current_stage' => 'hrd']);

        $this->actingAs($superAdmin)
            ->post(route('leaves.approve', $leave))
            ->assertRedirect();

        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertNull($leave->fresh()->current_stage);
        $this->assertSame($superAdmin->id, $leave->fresh()->approved_by);
    }

    public function test_super_admin_can_reject_leave(): void
    {
        $owner = $this->createUser('user');
        $superAdmin = $this->createUser('super_admin');
        $leave = $this->createLeave($owner);

        $this->actingAs($superAdmin)
            ->post(route('leaves.reject', $leave))
            ->assertRedirect();

        $this->assertSame('revision', $leave->fresh()->status);
        $this->assertSame($superAdmin->id, $leave->fresh()->approved_by);
    }

    public function test_approved_by_is_stored_correctly(): void
    {
        $owner = $this->createUser('user');
        $manager = $this->createUser('manager');
        $leave = $this->createLeave($owner);

        app(LeaveService::class)->approve($manager, $leave);

        $this->assertSame($manager->id, $leave->fresh()->approved_by);
        $this->assertTrue($leave->fresh()->approver->is($manager));
    }

    public function test_approval_notes_are_stored(): void
    {
        $owner = $this->createUser('user');
        $manager = $this->createUser('manager');
        $leave = $this->createLeave($owner);

        app(LeaveService::class)->reject($manager, $leave, 'No quota remaining');

        $this->assertSame('No quota remaining', $leave->fresh()->approval_notes);
    }

    public function test_cancelled_leave_is_not_counted_as_pending_approval(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $leave = $this->createLeave($owner);

        app(LeaveService::class)->cancel($owner, $leave);

        $data = app(DashboardService::class)->getDashboardData($hrd);
        $pending = collect($data['cards'])->firstWhere('id', 'pending_approval');

        $this->assertSame(0, $pending['value']);
    }

    public function test_dashboard_pending_leave_changes_after_approval(): void
    {
        $owner = $this->createUser('user');
        $manager = $this->createUser('manager');
        $hrd = $this->createUser('hrd');
        $leave = $this->createLeave($owner);

        $before = app(DashboardService::class)->getDashboardData($hrd);
        $pendingBefore = collect($before['cards'])->firstWhere('id', 'pending_approval');

        $this->assertSame(1, $pendingBefore['value']);

        app(LeaveService::class)->approve($manager, $leave);

        $afterManager = app(DashboardService::class)->getDashboardData($hrd);
        $pendingAfterManager = collect($afterManager['cards'])->firstWhere('id', 'pending_approval');

        $this->assertSame(1, $pendingAfterManager['value']);

        app(LeaveService::class)->approve($hrd, $leave);

        $afterHrd = app(DashboardService::class)->getDashboardData($hrd);
        $pendingAfterHrd = collect($afterHrd['cards'])->firstWhere('id', 'pending_approval');

        $this->assertSame(0, $pendingAfterHrd['value']);
    }

    public function test_leave_today_card_uses_real_database_data(): void
    {
        $owner = $this->createUser('user');
        $superAdmin = $this->createUser('super_admin');

        $this->createLeave($owner, [
            'status' => 'approved',
            'start_date' => today()->format('Y-m-d'),
            'end_date' => today()->format('Y-m-d'),
        ]);

        $data = app(DashboardService::class)->getDashboardData($superAdmin);

        $leaveToday = collect($data['cards'])->firstWhere('id', 'leave_today');

        $this->assertSame(1, $leaveToday['value']);
    }

    public function test_role_authorization_cannot_be_bypassed_via_direct_http(): void
    {
        $owner = $this->createUser('user');
        $attacker = $this->createUser('user');
        $leave = $this->createLeave($owner);

        $this->actingAs($attacker)
            ->post(route('leaves.cancel', $leave))
            ->assertForbidden();
        $this->actingAs($attacker)
            ->post(route('leaves.approve', $leave))
            ->assertForbidden();
        $this->actingAs($attacker)
            ->post(route('leaves.reject', $leave))
            ->assertForbidden();

        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertNull($leave->fresh()->approved_by);
    }

    public function test_manager_sees_and_approves_a_subordinate_leave(): void
    {
        $manager = $this->createUser('manager');
        $subordinate = $this->createUser('user', ['supervisor_id' => $manager->id]);
        $outsider = $this->createUser('user');
        $leave = $this->createLeave($subordinate, ['reason' => 'Subordinate leave']);
        $this->createLeave($outsider, ['reason' => 'Outsider leave']);

        $response = $this->actingAs($manager)->get(route('leaves.index', ['view' => 'my_approvals']));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('leaves.total', 1)
            ->where('leaves.data.0.reason', 'Subordinate leave')
            ->where('can.manage', true));

        $this->actingAs($manager)
            ->post(route('leaves.approve', $leave))
            ->assertRedirect();

        $this->assertSame('hrd', $leave->fresh()->current_stage);
        $this->assertSame($manager->id, $leave->fresh()->approved_by);
    }

    /**
     * @return array{start_date: string, end_date: string, reason: string}
     */
    private function validPayload(): array
    {
        return [
            'start_date' => today()->format('Y-m-d'),
            'end_date' => today()->format('Y-m-d'),
            'reason' => 'Annual leave',
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUser(string $roleName, array $attributes = []): User
    {
        $role = Role::query()->firstOrCreate(['name' => $roleName], ['name' => $roleName]);

        $user = User::factory()->create(['role_id' => $role->id, ...$attributes]);

        // The leave quota check needs a balance row for the current year.
        LeaveBalance::query()->firstOrCreate(
            ['user_id' => $user->id, 'year' => (int) now()->year],
            [
                'carry_over_days' => 0,
                'annual_quota_days' => 12,
                'carry_over_remaining' => 0,
                'annual_remaining' => 12,
            ],
        );

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createLeave(User $user, array $overrides = []): LeaveRequest
    {
        return LeaveRequest::query()->create([...[
            'user_id' => $user->id,
            'start_date' => today()->format('Y-m-d'),
            'end_date' => today()->format('Y-m-d'),
            'reason' => 'Annual leave',
            'status' => 'pending',
            'current_stage' => 'manager',
        ], ...$overrides]);
    }
}
