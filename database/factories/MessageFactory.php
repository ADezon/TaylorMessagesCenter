<?php

namespace Database\Factories;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'contact_id' => Contact::factory(),
            'operator_id' => null,
            'direction' => MessageDirection::Inbound,
            'origin' => MessageOrigin::Customer,
            'type' => MessageType::Text,
            'body' => fake()->sentence(),
            'whatsapp_message_id' => 'wamid.'.fake()->unique()->uuid(),
            'status' => MessageStatus::Received,
        ];
    }

    public function inbound(): static
    {
        return $this->state(fn (array $attributes) => [
            'direction' => MessageDirection::Inbound,
            'origin' => MessageOrigin::Customer,
        ]);
    }

    public function outbound(): static
    {
        return $this->state(fn (array $attributes) => [
            'direction' => MessageDirection::Outbound,
            'origin' => MessageOrigin::Operator,
            'operator_id' => User::factory(),
            'status' => MessageStatus::Sent,
            'sent_at' => now(),
        ]);
    }

    public function system(): static
    {
        return $this->state(fn (array $attributes) => [
            'direction' => MessageDirection::Outbound,
            'origin' => MessageOrigin::System,
            'operator_id' => null,
        ]);
    }
}
