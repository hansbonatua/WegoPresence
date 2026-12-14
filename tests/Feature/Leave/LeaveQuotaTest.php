<?php

namespace Tests\Feature\Leave;

use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\WorkingDayCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveQuotaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Monday, 14 December 2026.
     */
    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-14 08:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_working_days_skip_weekends_and_holidays(): void
    {
        $calculator = app(WorkingDayCalculator::class);

        $this->assertSame(5, $calculator->calculate('2026-12-14', '2026-12-18'));
        $this->assertSame(0, $calculator->calculate('2026-12-12', '2026-12-13'));
        $this->assertSame(5, $calculator->calculate('2026-12-14', '2026-12-20'));

        $this->createHoliday('2026-12-16', 'Libur Nasional Uji');

        $this->assertSame(4, $calculator->calculate('2026-12-14', '2026-12-18'));
    }

    public function test_request_longer_than_the_grand_total_is_rejected(): void
    {
        $user = $this->createUser('user');
        $this->giveBalance($user, carryOver: 0, quota: 3);

        $response = $this->actingAs($user)->post(route('leaves.store'), [
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-18',
            'reason' => 'A full working week',
        ]);

        $response->assertSessionHasErrors([
            'end_date' => 'Sisa cuti tidak mencukupi',
        ]);
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_quota_is_deducted_fifo_on_the_final_approval(): void
    {
        $employee = $this->createUser('user');
        $manager = $this->createUser('manager');
        $hrd = $this->createUser('hrd');

        $this->giveBalance($employee, carryOver: 2, quota: 10);

        $this->actingAs($employee)
            ->post(route('leaves.store'), [
                'start_date' => '2026-12-14',
                'end_date' => '2026-12-16',
                'reason' => 'Three working days',
            ])
            ->assertRedirect();

        $leave = LeaveRequest::query()->firstOrFail();

        $this->assertSame(3, $leave->working_days);

        $this->actingAs($manager)
            ->post(route('leaves.approve', $leave))
            ->assertRedirect();

        $this->assertSame('hrd', $leave->fresh()->current_stage);
        $this->assertSame(2, $this->balanceOf($employee)->carry_over_remaining);
        $this->assertSame(10, $this->balanceOf($employee)->annual_remaining);

        $this->actingAs($hrd)
            ->post(route('leaves.approve', $leave))
            ->assertRedirect();

        $leave->refresh();

        $this->assertSame('approved', $leave->status);
        $this->assertSame(2, $leave->carry_over_used);
        $this->assertSame(1, $leave->annual_used);

        $balance = $this->balanceOf($employee);

        $this->assertSame(0, $balance->carry_over_remaining);
        $this->assertSame(9, $balance->annual_remaining);
    }

    public function test_cancelling_an_approved_leave_returns_the_quota(): void
    {
        $employee = $this->createUser('user');
        $manager = $this->createUser('manager');
        $hrd = $this->createUser('hrd');

        $this->giveBalance($employee, carryOver: 2, quota: 10);

        $this->actingAs($employee)->post(route('leaves.store'), [
            'start_date' => '2026-12-14',
            'end_date' => '2026-12-16',
            'reason' => 'Three working days',
        ])->assertRedirect();

        $leave = LeaveRequest::query()->firstOrFail();

        $this->actingAs($manager)->post(route('leaves.approve', $leave))->assertRedirect();
        $this->actingAs($hrd)->post(route('leaves.approve', $leave))->assertRedirect();

        $this->assertSame(0, $this->balanceOf($employee)->carry_over_remaining);
        $this->assertSame(9, $this->balanceOf($employee)->annual_remaining);

        $this->actingAs($employee)
            ->post(route('leaves.cancel', $leave))
            ->assertRedirect();

        $this->assertSame('cancelled', $leave->fresh()->status);

        $balance = $this->balanceOf($employee);

        $this->assertSame(2, $balance->carry_over_remaining);
        $this->assertSame(10, $balance->annual_remaining);
    }

    private function createUser(string $roleName): User
    {
        $role = Role::query()->firstOrCreate(['name' => $roleName], ['name' => $roleName]);

        return User::factory()->create([
            'role_id' => $role->id,
            'status' => 'active',
        ]);
    }

    private function giveBalance(User $user, int $carryOver, int $quota): LeaveBalance
    {
        return LeaveBalance::query()->create([
            'user_id' => $user->id,
            'year' => (int) now()->year,
            'carry_over_days' => $carryOver,
            'annual_quota_days' => $quota,
            'carry_over_remaining' => $carryOver,
            'annual_remaining' => $quota,
        ]);
    }

    private function balanceOf(User $user): LeaveBalance
    {
        return LeaveBalance::query()
            ->where('user_id', $user->id)
            ->where('year', (int) now()->year)
            ->firstOrFail();
    }

    private function createHoliday(string $date, string $name): void
    {
        Holiday::query()->create([
            'date' => $date,
            'name' => $name,
            'is_national' => true,
        ]);
    }
}
