<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            BusinessHoursSeeder::class,
            AutoReplyRulesSeeder::class,
            SettingsSeeder::class,
            TagSeeder::class,
            ConversationStarterTemplateSeeder::class,
        ]);
    }
}
