<?php

namespace Database\Factories;

use App\Models\ConversationStarterTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConversationStarterTemplate> */
class ConversationStarterTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->lexify('template_??????'),
            'language' => 'en',
            'description' => fake()->sentence(),
        ];
    }
}
