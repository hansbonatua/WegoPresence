<?php

namespace App\Support;

use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

class WorkingDayCalculator
{
    /**
     * Count the working days between two dates. Saturdays, Sundays and
     * every date stored in the `holidays` table are skipped.
     */
    public function calculate(string $startDate, string $endDate): int
    {
        $start = CarbonImmutable::parse($startDate)->startOfDay();
        $end = CarbonImmutable::parse($endDate)->startOfDay();

        if ($end->lessThan($start)) {
            return 0;
        }

        $holidays = Holiday::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get(['date'])
            ->map(fn (Holiday $holiday) => $holiday->date->format('Y-m-d'))
            ->flip();

        $workingDays = 0;

        foreach (CarbonPeriod::create($start, $end) as $day) {
            if ($day->isWeekend() || $holidays->has($day->format('Y-m-d'))) {
                continue;
            }

            $workingDays++;
        }

        return $workingDays;
    }
}
