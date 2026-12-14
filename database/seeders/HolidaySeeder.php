<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;

class HolidaySeeder extends Seeder
{
    /**
     * National holidays for 2024-2026. The dates follow the official
     * government calendar; religious holidays are approximate and can be
     * corrected here when the final decree is published.
     */
    public function run(): void
    {
        $holidays = [
            // 2024
            ['date' => '2024-01-01', 'name' => 'Tahun Baru Masehi'],
            ['date' => '2024-02-10', 'name' => 'Tahun Baru Imlek'],
            ['date' => '2024-03-11', 'name' => 'Hari Suci Nyepi'],
            ['date' => '2024-03-29', 'name' => 'Wafat Isa Al Masih'],
            ['date' => '2024-04-10', 'name' => 'Idul Fitri 1445 H'],
            ['date' => '2024-04-11', 'name' => 'Idul Fitri 1445 H (Hari Kedua)'],
            ['date' => '2024-05-01', 'name' => 'Hari Buruh Internasional'],
            ['date' => '2024-05-09', 'name' => 'Kenaikan Isa Al Masih'],
            ['date' => '2024-06-01', 'name' => 'Hari Lahir Pancasila'],
            ['date' => '2024-06-17', 'name' => 'Idul Adha 1445 H'],
            ['date' => '2024-08-17', 'name' => 'Hari Kemerdekaan Republik Indonesia'],
            ['date' => '2024-12-25', 'name' => 'Hari Raya Natal'],

            // 2025
            ['date' => '2025-01-01', 'name' => 'Tahun Baru Masehi'],
            ['date' => '2025-01-29', 'name' => 'Tahun Baru Imlek'],
            ['date' => '2025-03-29', 'name' => 'Hari Suci Nyepi'],
            ['date' => '2025-03-31', 'name' => 'Idul Fitri 1446 H'],
            ['date' => '2025-04-01', 'name' => 'Idul Fitri 1446 H (Hari Kedua)'],
            ['date' => '2025-04-18', 'name' => 'Wafat Isa Al Masih'],
            ['date' => '2025-05-01', 'name' => 'Hari Buruh Internasional'],
            ['date' => '2025-05-29', 'name' => 'Kenaikan Isa Al Masih'],
            ['date' => '2025-06-01', 'name' => 'Hari Lahir Pancasila'],
            ['date' => '2025-06-06', 'name' => 'Idul Adha 1446 H'],
            ['date' => '2025-08-17', 'name' => 'Hari Kemerdekaan Republik Indonesia'],
            ['date' => '2025-12-25', 'name' => 'Hari Raya Natal'],

            // 2026
            ['date' => '2026-01-01', 'name' => 'Tahun Baru Masehi'],
            ['date' => '2026-02-17', 'name' => 'Tahun Baru Imlek'],
            ['date' => '2026-03-19', 'name' => 'Hari Suci Nyepi'],
            ['date' => '2026-03-20', 'name' => 'Idul Fitri 1447 H'],
            ['date' => '2026-03-21', 'name' => 'Idul Fitri 1447 H (Hari Kedua)'],
            ['date' => '2026-04-03', 'name' => 'Wafat Isa Al Masih'],
            ['date' => '2026-05-01', 'name' => 'Hari Buruh Internasional'],
            ['date' => '2026-05-14', 'name' => 'Kenaikan Isa Al Masih'],
            ['date' => '2026-05-27', 'name' => 'Idul Adha 1447 H'],
            ['date' => '2026-06-01', 'name' => 'Hari Lahir Pancasila'],
            ['date' => '2026-08-17', 'name' => 'Hari Kemerdekaan Republik Indonesia'],
            ['date' => '2026-12-25', 'name' => 'Hari Raya Natal'],
        ];

        foreach ($holidays as $holiday) {
            Holiday::query()->updateOrCreate(
                ['date' => $holiday['date']],
                ['name' => $holiday['name'], 'is_national' => true],
            );
        }
    }
}
