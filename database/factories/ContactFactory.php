<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    public function definition(): array
    {
        return [
            'whatsapp_id' => fake()->unique()->numerify('###########'),
            'phone_number' => '+'.fake()->unique()->numerify('1##########'),
            'display_name' => fake()->name(),
            'profile_name' => fake()->firstName(),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }
}
