<?php

namespace Tests\Feature\Leave;

use App\Models\LeaveBalance;
use App\Models\Role;
use App\Models\User;
use App\Services\LeaveQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class LeaveQuotaExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-07-01 00:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_expire_carry_over_resets_remaining_to_zero(): void
    {
        $balance = $this->createBalance((int) now()->year, carryOverRemaining: 3, annualRemaining: 10);

        $affected = app(LeaveQuotaService::class)->expireCarryOver();

        $balance->refresh();

        $this->assertSame(1, $affected);
        $this->assertSame(0, $balance->carry_over_remaining);
        $this->assertSame(10, $balance->annual_remaining);
        $this->assertNotNull($balance->carry_over_expired_at);
    }

    public function test_expire_carry_over_ignores_zero_remaining(): void
    {
        $balance = $this->createBalance((int) now()->year, carryOverRemaining: 0, annualRemaining: 8);

        $affected = app(LeaveQuotaService::class)->expireCarryOver();

        $balance->refresh();

        $this->assertSame(0, $affected);
        $this->assertSame(0, $balance->carry_over_remaining);
        $this->assertSame(8, $balance->annual_remaining);
        $this->assertNull($balance->carry_over_expired_at);
    }

    public function test_expire_carry_over_ignores_other_years(): void
    {
        $balance = $this->createBalance((int) now()->year - 1, carryOverRemaining: 5, annualRemaining: 10);

        $affected = app(LeaveQuotaService::class)->expireCarryOver();

        $balance->refresh();

        $this->assertSame(0, $affected);
        $this->assertSame(5, $balance->carry_over_remaining);
        $this->assertSame(10, $balance->annual_remaining);
        $this->assertNull($balance->carry_over_expired_at);
    }

    public function test_expire_carry_over_command_logs_affected_count(): void
    {
        $this->createBalance((int) now()->year, carryOverRemaining: 2);
        $this->createBalance((int) now()->year, carryOverRemaining: 4);

        $exitCode = Artisan::call('leave:expire-carry-over');

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(
            '2 user(s)',
            Artisan::output(),
        );
    }

    private function createBalance(int $year, int $carryOverRemaining, int $annualRemaining = 10): LeaveBalance
    {
        $role = Role::query()->firstOrCreate(['name' => 'user'], ['name' => 'user']);

        $user = User::factory()->create(['role_id' => $role->id]);

        return LeaveBalance::query()->create([
            'user_id' => $user->id,
            'year' => $year,
            'carry_over_days' => $carryOverRemaining,
            'annual_quota_days' => $annualRemaining,
            'carry_over_remaining' => $carryOverRemaining,
            'annual_remaining' => $annualRemaining,
        ]);
    }
}
