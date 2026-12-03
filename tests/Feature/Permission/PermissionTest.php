<?php

namespace Tests\Feature\Permission;

use App\Models\ApprovalHistory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_their_own_permissions(): void
    {
        $user = $this->createUser('user');
        $this->createPermission($user, ['reason' => 'Family event']);

        $response = $this->actingAs($user)->get(route('permissions.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('permissions/index')
            ->where('permissions.total', 1)
            ->has('permissions.data', 1, fn ($item) => $item
                ->where('reason', 'Family event')
                ->where('status', 'pending')
                ->etc()));
    }

    public function test_user_cannot_view_other_users_permission(): void
    {
        $owner = $this->createUser('user');
        $other = $this->createUser('user');
        $permission = $this->createPermission($owner, ['reason' => 'Secret reason']);

        Gate::forUser($other)->denies('view', $permission);

        $response = $this->actingAs($other)->get(route('permissions.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('permissions.total', 0));
    }

    public function test_user_can_create_permission(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('permissions.store'), [
            'type' => 'official',
            'start_date' => today()->format('Y-m-d'),
            'reason' => 'Company meeting outside office',
        ]);

        $response->assertRedirect(route('permissions.index'));

        $permission = Permission::query()->firstOrFail();

        $this->assertSame($user->id, $permission->user_id);
        $this->assertSame('official', $permission->type);
        $this->assertSame(today()->format('Y-m-d'), $permission->start_date->format('Y-m-d'));
        $this->assertSame('Company meeting outside office', $permission->reason);
    }

    public function test_new_permission_always_starts_as_pending(): void
    {
        $user = $this->createUser('user');

        $this->actingAs($user)->post(route('permissions.store'), $this->validPayload());

        $this->assertSame('pending', Permission::query()->firstOrFail()->status);
    }

    public function test_user_cannot_set_the_status_on_create(): void
    {
        $user = $this->createUser('user');

        $this->actingAs($user)->post(
            route('permissions.store'),
            [...$this->validPayload(), 'status' => 'approved'],
        );

        $this->assertSame('pending', Permission::query()->firstOrFail()->status);
        $this->assertNull(Permission::query()->firstOrFail()->approved_by);
    }

    public function test_user_id_from_request_is_ignored(): void
    {
        $user = $this->createUser('user');
        $target = $this->createUser('user');

        $this->actingAs($user)->post(
            route('permissions.store'),
            [...$this->validPayload(), 'user_id' => $target->id],
        );

        $this->assertSame($user->id, Permission::query()->firstOrFail()->user_id);
    }

    public function test_user_can_cancel_their_pending_permission(): void
    {
        $user = $this->createUser('user');
        $permission = $this->createPermission($user);

        $response = $this->actingAs($user)->post(
            route('permissions.cancel', $permission),
        );

        $response->assertRedirect();
        $this->assertSame('cancelled', $permission->fresh()->status);
    }

    public function test_user_cannot_cancel_an_approved_permission(): void
    {
        $user = $this->createUser('user');
        $permission = $this->createPermission($user, ['status' => 'approved']);

        $response = $this->actingAs($user)->post(
            route('permissions.cancel', $permission),
        );

        $response->assertForbidden();
        $this->assertSame('approved', $permission->fresh()->status);
    }

    public function test_user_cannot_approve_permission(): void
    {
        $owner = $this->createUser('user');
        $user = $this->createUser('user');
        $permission = $this->createPermission($owner);

        $response = $this->actingAs($user)->post(
            route('permissions.approve', $permission),
        );

        $response->assertForbidden();
        $this->assertSame('pending', $permission->fresh()->status);
    }

    public function test_user_cannot_reject_permission(): void
    {
        $owner = $this->createUser('user');
        $user = $this->createUser('user');
        $permission = $this->createPermission($owner);

        $response = $this->actingAs($user)->post(
            route('permissions.reject', $permission),
        );

        $response->assertForbidden();
        $this->assertSame('pending', $permission->fresh()->status);
    }

    public function test_hrd_sees_permissions_waiting_at_their_stage(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $permission = $this->createPermission($owner, [
            'reason' => 'Admin visible reason',
            'current_stage' => 'hrd',
        ]);

        $response = $this->actingAs($hrd)->get(
            route('permissions.index', ['view' => 'my_approvals']),
        );

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('permissions.total', 1)
            ->has('permissions.data', 1, fn ($item) => $item
                ->where('id', $permission->id)
                ->where('reason', 'Admin visible reason')
                ->etc()));
    }

    public function test_hrd_can_approve_permission(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $permission = $this->createPermission($owner, ['current_stage' => 'hrd']);

        $response = $this->actingAs($hrd)->post(
            route('permissions.approve', $permission),
            ['approval_notes' => 'Looks good'],
        );

        $response->assertRedirect();

        $this->assertSame('approved', $permission->fresh()->status);
        $this->assertSame($hrd->id, $permission->fresh()->approved_by);
        $this->assertSame('Looks good', $permission->fresh()->approval_notes);
    }

    public function test_hrd_can_reject_permission(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $permission = $this->createPermission($owner, ['current_stage' => 'hrd']);

        $response = $this->actingAs($hrd)->post(
            route('permissions.reject', $permission),
            ['approval_notes' => 'Not enough detail'],
        );

        $response->assertRedirect();

        $this->assertSame('revision', $permission->fresh()->status);
        $this->assertSame($hrd->id, $permission->fresh()->approved_by);
        $this->assertSame('Not enough detail', $permission->fresh()->approval_notes);
    }

    public function test_hrd_cannot_modify_a_finalized_permission(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $approved = $this->createPermission($owner, ['status' => 'approved']);
        $rejected = $this->createPermission($owner, ['status' => 'rejected']);

        $this->actingAs($hrd)
            ->post(route('permissions.approve', $approved))
            ->assertForbidden();
        $this->actingAs($hrd)
            ->post(route('permissions.reject', $rejected))
            ->assertForbidden();

        $this->assertSame('approved', $approved->fresh()->status);
        $this->assertSame('rejected', $rejected->fresh()->status);
    }

    public function test_super_admin_can_view_pending_approvals(): void
    {
        $owner = $this->createUser('user');
        $superAdmin = $this->createUser('super_admin');
        $permission = $this->createPermission($owner, ['reason' => 'Super admin visible reason']);

        $response = $this->actingAs($superAdmin)->get(
            route('permissions.index', ['view' => 'my_approvals']),
        );

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('permissions.total', 1)
            ->has('permissions.data', 1, fn ($item) => $item
                ->where('id', $permission->id)
                ->etc()));
    }

    public function test_super_admin_can_approve_permission(): void
    {
        $owner = $this->createUser('user');
        $superAdmin = $this->createUser('super_admin');
        $permission = $this->createPermission($owner, ['current_stage' => 'hrd']);

        $this->actingAs($superAdmin)
            ->post(route('permissions.approve', $permission))
            ->assertRedirect();

        $this->assertSame('approved', $permission->fresh()->status);
        $this->assertSame($superAdmin->id, $permission->fresh()->approved_by);
    }

    public function test_super_admin_can_reject_permission(): void
    {
        $owner = $this->createUser('user');
        $superAdmin = $this->createUser('super_admin');
        $permission = $this->createPermission($owner);

        $this->actingAs($superAdmin)
            ->post(route('permissions.reject', $permission))
            ->assertRedirect();

        $this->assertSame('revision', $permission->fresh()->status);
    }

    public function test_obsolete_end_date_field_is_ignored(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('permissions.store'), [
            ...$this->validPayload(),
            'end_date' => today()->subDay()->format('Y-m-d'),
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('pending', Permission::query()->firstOrFail()->status);
        $this->assertSame(
            today()->format('Y-m-d'),
            Permission::query()->firstOrFail()->start_date->format('Y-m-d'),
        );
    }

    public function test_invalid_date_format_is_rejected(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('permissions.store'), [
            ...$this->validPayload(),
            'start_date' => 'not-a-date',
        ]);

        $response->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('permissions', 0);
    }

    public function test_empty_reason_is_rejected(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('permissions.store'), [
            ...$this->validPayload(),
            'reason' => '',
        ]);

        $response->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('permissions', 0);
    }

    public function test_invalid_type_is_rejected(): void
    {
        $user = $this->createUser('user');

        $response = $this->actingAs($user)->post(route('permissions.store'), [
            ...$this->validPayload(),
            'type' => 'holiday',
        ]);

        $response->assertSessionHasErrors('type');
        $this->assertDatabaseCount('permissions', 0);
    }

    public function test_permission_today_card_uses_real_database_data(): void
    {
        $owner = $this->createUser('user');
        $superAdmin = $this->createUser('super_admin');

        $this->createPermission($owner, [
            'status' => 'approved',
            'start_date' => today()->format('Y-m-d'),
        ]);

        $data = app(DashboardService::class)->getDashboardData($superAdmin);

        $permissionToday = collect($data['cards'])->firstWhere('id', 'permission_today');

        $this->assertSame(1, $permissionToday['value']);
    }

    public function test_pending_approval_card_changes_after_approval(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $permission = $this->createPermission($owner, ['current_stage' => 'hrd']);

        $before = app(DashboardService::class)->getDashboardData($hrd);
        $pendingBefore = collect($before['cards'])->firstWhere('id', 'pending_approval');

        $this->assertSame(1, $pendingBefore['value']);

        app(PermissionService::class)->approve($hrd, $permission);

        $after = app(DashboardService::class)->getDashboardData($hrd);
        $pendingAfter = collect($after['cards'])->firstWhere('id', 'pending_approval');

        $this->assertSame(0, $pendingAfter['value']);
    }

    public function test_cancelled_permission_is_not_counted_as_pending(): void
    {
        $owner = $this->createUser('user');
        $hrd = $this->createUser('hrd');
        $permission = $this->createPermission($owner, ['current_stage' => 'hrd']);

        app(PermissionService::class)->cancel($owner, $permission);

        $data = app(DashboardService::class)->getDashboardData($hrd);
        $pending = collect($data['cards'])->firstWhere('id', 'pending_approval');

        $this->assertSame(0, $pending['value']);
    }

    public function test_employee_permission_flows_from_manager_to_hrd(): void
    {
        $employee = $this->createUser('user');
        $manager = $this->createUser('manager');
        $hrd = $this->createUser('hrd');

        $this->actingAs($employee)
            ->post(route('permissions.store'), $this->validPayload())
            ->assertRedirect();

        $permission = Permission::query()->firstOrFail();

        $this->assertSame('manager', $permission->current_stage);

        $this->actingAs($manager)
            ->post(route('permissions.approve', $permission))
            ->assertRedirect();

        $this->assertSame('pending', $permission->fresh()->status);
        $this->assertSame('hrd', $permission->fresh()->current_stage);

        $this->actingAs($hrd)
            ->post(route('permissions.approve', $permission))
            ->assertRedirect();

        $this->assertSame('approved', $permission->fresh()->status);
        $this->assertNull($permission->fresh()->current_stage);
        $this->assertSame(
            ['manager', 'hrd'],
            ApprovalHistory::query()
                ->where('approvable_type', Permission::class)
                ->where('approvable_id', $permission->id)
                ->orderBy('id')
                ->pluck('stage')
                ->all(),
        );
    }

    public function test_manager_sees_and_approves_a_subordinate_permission(): void
    {
        $manager = $this->createUser('manager');
        $subordinate = $this->createUser('user', ['supervisor_id' => $manager->id]);
        $outsider = $this->createUser('user');
        $permission = $this->createPermission($subordinate, ['reason' => 'Subordinate reason']);
        $this->createPermission($outsider, ['reason' => 'Outsider reason']);

        $response = $this->actingAs($manager)->get(
            route('permissions.index', ['view' => 'my_approvals']),
        );

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('permissions.total', 1)
            ->where('permissions.data.0.reason', 'Subordinate reason')
            ->where('can.manage', true));

        $this->actingAs($manager)
            ->post(route('permissions.approve', $permission))
            ->assertRedirect();

        $this->assertSame('hrd', $permission->fresh()->current_stage);
        $this->assertSame($manager->id, $permission->fresh()->approved_by);
    }

    /**
     * @return array{type: string, start_date: string, reason: string}
     */
    private function validPayload(): array
    {
        return [
            'type' => 'personal',
            'start_date' => today()->format('Y-m-d'),
            'reason' => 'Family event',
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUser(string $roleName, array $attributes = []): User
    {
        $role = Role::query()->firstOrCreate(['name' => $roleName], ['name' => $roleName]);

        return User::factory()->create(['role_id' => $role->id, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createPermission(User $user, array $overrides = []): Permission
    {
        return Permission::query()->create([...[
            'user_id' => $user->id,
            'type' => 'personal',
            'start_date' => today()->format('Y-m-d'),
            'reason' => 'Family event',
            'status' => 'pending',
            'current_stage' => 'manager',
        ], ...$overrides]);
    }
}
