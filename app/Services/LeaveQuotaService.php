<?php

namespace App\Services;

use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\User;

class LeaveQuotaService
{
    /**
     * The live quota of the user for the current year.
     *
     * @return array{carry_over: int, quota: int, grand_total: int}
     */
    public function getBalance(User $user): array
    {
        $balance = $this->balance($user);

        return [
            'carry_over' => $balance->carry_over_remaining,
            'quota' => $balance->annual_remaining,
            'grand_total' => $balance->carry_over_remaining + $balance->annual_remaining,
        ];
    }

    /**
     * Take the working days from the carried-over balance first and from
     * the annual quota only when the carried-over balance is not enough.
     * The split is stored on the request so it can be returned exactly.
     */
    public function deductFifo(User $user, LeaveRequest $leave, int $workingDays): void
    {
        if ($workingDays <= 0) {
            return;
        }

        $balance = $this->balance($user);

        $fromCarryOver = min($workingDays, $balance->carry_over_remaining);
        $fromAnnual = min($workingDays - $fromCarryOver, $balance->annual_remaining);

        $balance->update([
            'carry_over_remaining' => $balance->carry_over_remaining - $fromCarryOver,
            'annual_remaining' => $balance->annual_remaining - $fromAnnual,
        ]);

        $leave->update([
            'carry_over_used' => $fromCarryOver,
            'annual_used' => $fromAnnual,
        ]);
    }

    /**
     * Give back the amounts a request took from each bucket.
     */
    public function refund(User $user, LeaveRequest $leave): void
    {
        $balance = $this->balance($user);

        $balance->update([
            'carry_over_remaining' => $balance->carry_over_remaining + $leave->carry_over_used,
            'annual_remaining' => $balance->annual_remaining + $leave->annual_used,
        ]);
    }

    /**
     * Expire the carried-over remaining days for the current year. Only
     * `carry_over_remaining` is reset; the annual bucket is untouched.
     *
     * @return int Number of balance rows that were expired.
     */
    public function expireCarryOver(): int
    {
        return LeaveBalance::query()
            ->where('year', (int) now()->year)
            ->where('carry_over_remaining', '>', 0)
            ->update([
                'carry_over_remaining' => 0,
                'carry_over_expired_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * The balance row of the current year. A missing row is created with
     * zero values, so a user without an HRD quota cannot take leave yet.
     */
    private function balance(User $user): LeaveBalance
    {
        return LeaveBalance::query()->firstOrCreate(
            ['user_id' => $user->id, 'year' => (int) now()->year],
            [
                'carry_over_days' => 0,
                'annual_quota_days' => 0,
                'carry_over_remaining' => 0,
                'annual_remaining' => 0,
            ],
        );
    }
}
