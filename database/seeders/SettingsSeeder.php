<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        Setting::firstOrCreate(
            ['key' => 'unassigned_conversation_timeout_seconds'],
            [
                'value' => '300',
                'type' => 'integer',
            ],
        );

        Setting::firstOrCreate(
            ['key' => 'default_timezone'],
            [
                'value' => Setting::DEFAULT_TIMEZONE,
                'type' => 'string',
            ],
        );

        Setting::firstOrCreate(
            ['key' => 'conversation_auto_close_hours'],
            [
                'value' => (string) Setting::DEFAULT_AUTO_CLOSE_HOURS,
                'type' => 'integer',
            ],
        );
    }
}
