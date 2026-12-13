<?php

namespace Database\Seeders;

use App\Models\BusinessHour;
use Illuminate\Database\Seeder;

class BusinessHoursSeeder extends Seeder
{
    public function run(): void
    {
        $weekdays = [
            1 => ['opens' => '09:00', 'closes' => '18:00'],
            2 => ['opens' => '09:00', 'closes' => '18:00'],
            3 => ['opens' => '09:00', 'closes' => '18:00'],
            4 => ['opens' => '09:00', 'closes' => '18:00'],
            5 => ['opens' => '09:00', 'closes' => '15:00'],
            6 => ['opens' => null, 'closes' => null],
            7 => ['opens' => null, 'closes' => null],
        ];

        foreach ($weekdays as $day => $times) {
            BusinessHour::firstOrCreate(
                ['weekday' => $day],
                [
                    'is_open' => $times['opens'] !== null,
                    'opens_at' => $times['opens'],
                    'closes_at' => $times['closes'],
                ],
            );
        }
    }
}
