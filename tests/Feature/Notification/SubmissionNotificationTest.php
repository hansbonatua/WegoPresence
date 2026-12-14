<?php

namespace Tests\Feature\Notification;

use App\Models\Role;
use App\Models\User;
use App\Notifications\ApprovalRequestSubmittedNotification;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SubmissionNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_receives_notification_when_stage_is_manager(): void
    {
        Notification::fake();

        $manager = $this->createUser('manager');
        $employee = $this->createUser('user', ['supervisor_id' => $manager->id]);
        $otherManager = $this->createUser('manager');

        $permission = app(PermissionService::class)->create($employee, $this->payload());

        $this->assertSame('manager', $permission->current_stage);

        Notification::assertSentTo(
            $manager,
            ApprovalRequestSubmittedNotification::class,
            fn (ApprovalRequestSubmittedNotification $notification, array $channels): bool => $channels === ['mail', 'database'],
        );

        Notification::assertNotSentTo($otherManager, ApprovalRequestSubmittedNotification::class);
    }

    public function test_notification_falls_back_to_hrd_when_requester_has_no_supervisor(): void
    {
        Notification::fake();

        $employee = $this->createUser('user');
        $firstHrd = $this->createUser('hrd');
        $secondHrd = $this->createUser('hrd');

        $this->assertNull($employee->supervisor_id);

        app(PermissionService::class)->create($employee, $this->payload());

        Notification::assertSentTo($firstHrd, ApprovalRequestSubmittedNotification::class);
        Notification::assertSentTo($secondHrd, ApprovalRequestSubmittedNotification::class);
    }

    public function test_all_hrd_users_receive_notification_when_stage_is_hrd(): void
    {
        Notification::fake();

        $manager = $this->createUser('manager');
        $firstHrd = $this->createUser('hrd');
        $secondHrd = $this->createUser('hrd');
        $director = $this->createUser('director');

        $permission = app(PermissionService::class)->create($manager, $this->payload());

        $this->assertSame('hrd', $permission->current_stage);

        Notification::assertSentTo($firstHrd, ApprovalRequestSubmittedNotification::class);
        Notification::assertSentTo($secondHrd, ApprovalRequestSubmittedNotification::class);
        Notification::assertNotSentTo($director, ApprovalRequestSubmittedNotification::class);
    }

    public function test_requester_does_not_receive_their_own_notification(): void
    {
        Notification::fake();

        // A director submits to the director stage, so all directors are
        // recipients and the requester must be filtered out of that list.
        $requester = $this->createUser('director');
        $otherDirector = $this->createUser('director');

        $permission = app(PermissionService::class)->create($requester, $this->payload());

        $this->assertSame('director', $permission->current_stage);

        Notification::assertNotSentTo($requester, ApprovalRequestSubmittedNotification::class);
        Notification::assertSentTo($otherDirector, ApprovalRequestSubmittedNotification::class);
    }

    public function test_database_notification_contains_module_and_url(): void
    {
        $manager = $this->createUser('manager');
        $employee = $this->createUser('user', ['supervisor_id' => $manager->id]);

        $permission = app(PermissionService::class)->create($employee, $this->payload());

        $notification = $manager->notifications()->firstOrFail();

        $this->assertSame('permission', $notification->data['module']);
        $this->assertSame('Izin', $notification->data['module_label']);
        $this->assertSame($permission->id, $notification->data['request_id']);
        $this->assertSame($employee->name, $notification->data['requester_name']);
        $this->assertSame(route('permissions.index'), $notification->data['url']);
    }

    public function test_mail_view_contains_requester_name_and_action_url(): void
    {
        $manager = $this->createUser('manager');
        $employee = $this->createUser('user', ['supervisor_id' => $manager->id]);

        $permission = app(PermissionService::class)->create($employee, $this->payload());

        $notification = new ApprovalRequestSubmittedNotification($permission);
        $html = $notification->toMail($manager)->render();

        $this->assertStringContainsString($employee->name, $html);
        $this->assertStringContainsString(route('permissions.index'), $html);
        $this->assertStringContainsString('Review Pengajuan', $html);
        $this->assertStringContainsString('Izin', $html);
    }

    /**
     * @return array{type: string, start_date: string, reason: string}
     */
    private function payload(): array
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
}
