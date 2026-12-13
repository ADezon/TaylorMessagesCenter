<?php

namespace Database\Seeders;

use App\Models\ConversationStarterTemplate;
use Illuminate\Database\Seeder;

class ConversationStarterTemplateSeeder extends Seeder
{
    public function run(): void
    {
        ConversationStarterTemplate::firstOrCreate(
            ['name' => 'general_info', 'language' => 'en'],
            ['description' => 'Información general en inglés.'],
        );
    }
}
