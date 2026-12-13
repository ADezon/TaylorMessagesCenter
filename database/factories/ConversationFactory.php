<?php

namespace Database\Factories;

use App\Enums\ConversationStatus;
use App\Models\Contact;
use App\Models\Conversation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'assigned_operator_id' => null,
            'status' => ConversationStatus::Pending,
            'source' => 'whatsapp',
            'priority' => 0,
            'started_at' => now(),
            'last_message_at' => now(),
            'out_of_hours' => false,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ConversationStatus::Pending,
            'assigned_operator_id' => null,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ConversationStatus::Active,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ConversationStatus::Closed,
            'closed_at' => now(),
        ]);
    }

    public function outOfHours(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ConversationStatus::OutOfHours,
            'out_of_hours' => true,
            'started_out_of_hours' => true,
        ]);
    }
}
