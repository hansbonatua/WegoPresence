<?php

namespace App\Console\Commands;

use App\Services\LeaveQuotaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExpireCarryOver extends Command
{
    protected $signature = 'leave:expire-carry-over';

    protected $description = 'Expire carry over leave balance for the current year';

    public function handle(): int
    {
        $affected = app(LeaveQuotaService::class)->expireCarryOver();

        Log::info('Leave carry over expired', [
            'year' => (int) now()->year,
            'affected' => $affected,
        ]);

        $this->info("Expired carry over for {$affected} user(s) in year ".now()->year);

        return self::SUCCESS;
    }
}
