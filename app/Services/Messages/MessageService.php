<?php

namespace App\Services\Messages;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Events\MessageDelivered;
use App\Events\MessageFailed;
use App\Events\MessageRead;
use App\Events\NewIncomingMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

class MessageService
{
    /**
     * @param array{
     *     id?: string|null,
     *     type?: string|null,
     *     body?: string|null,
     *     media_id?: string|null,
     *     timestamp?: int|string|null,
     *     profile_name?: string|null,
     * } $parsedMessage
     */
    public function createInboundMessage(
        Conversation $conversation,
        Contact $contact,
        array $parsedMessage,
    ): ?Message {
        $whatsappMessageId = $parsedMessage['id'] ?? null;

        if ($whatsappMessageId && Message::where('whatsapp_message_id', $whatsappMessageId)->exists()) {
            return null;
        }

        $rawProfileName = $parsedMessage['profile_name'] ?? null;
        $profileName = is_string($rawProfileName) ? Str::substr(Str::squish($rawProfileName), 0, 255) : '';

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'contact_id' => $contact->id,
            'operator_id' => null,
            'direction' => MessageDirection::Inbound,
            'origin' => MessageOrigin::Customer,
            'type' => MessageType::tryFrom($parsedMessage['type'] ?? '') ?? MessageType::Text,
            'body' => $parsedMessage['body'] ?? null,
            'whatsapp_message_id' => $whatsappMessageId,
            'whatsapp_media_id' => $parsedMessage['media_id'] ?? null,
            'whatsapp_profile_name' => $profileName === '' ? null : $profileName,
            'status' => MessageStatus::Received,
            'received_at' => $this->receivedAt($parsedMessage['timestamp'] ?? null),
        ]);

        NewIncomingMessage::dispatch($message);

        return $message;
    }

    public function receivedAt(mixed $rawTimestamp): ?CarbonInterface
    {
        $timestamp = filter_var($rawTimestamp, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => now()->addMinutes(5)->timestamp],
        ]);

        return $timestamp === false ? null : Date::createFromTimestamp($timestamp, 'UTC');
    }

    public function updateStatus(string $whatsappMessageId, string $status, ?string $errorCode = null, ?string $errorMessage = null): void
    {
        $message = Message::where('whatsapp_message_id', $whatsappMessageId)->first();

        if (! $message) {
            return;
        }

        switch ($status) {
            case 'sent':
                if ($message->status === MessageStatus::Queued || $message->status === MessageStatus::Sending) {
                    $message->update([
                        'status' => MessageStatus::Sent,
                        'sent_at' => now(),
                    ]);
                }
                break;

            case 'delivered':
                if ($message->status->value !== 'read') {
                    $message->update([
                        'status' => MessageStatus::Delivered,
                        'delivered_at' => now(),
                    ]);

                    MessageDelivered::dispatch($message);
                }
                break;

            case 'read':
                $message->update([
                    'status' => MessageStatus::Read,
                    'delivered_at' => $message->delivered_at ?? now(),
                    'read_at' => now(),
                ]);

                MessageRead::dispatch($message);
                break;

            case 'failed':
                $message->update([
                    'status' => MessageStatus::Failed,
                    'error_code' => $errorCode,
                    'error_message' => $errorMessage,
                    'failed_at' => now(),
                ]);

                MessageFailed::dispatch($message);
                break;
        }
    }
}
