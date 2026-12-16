<?php

use App\Console\Commands\ExpireCarryOver;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(ExpireCarryOver::class)
    ->yearlyOn(7, 1, '00:00')
    ->timezone('Asia/Jakarta');
