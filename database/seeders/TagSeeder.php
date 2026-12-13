<?php

namespace Database\Seeders;

use App\Models\Tag;
use Illuminate\Database\Seeder;

class TagSeeder extends Seeder
{
    public function run(): void
    {
        Tag::updateOrCreate(
            ['slug' => 'cliente'],
            [
                'name' => 'Cliente',
                'color' => '#3b82f6',
                'description' => 'Contactos que entran por WhatsApp.',
            ],
        );
    }
}
