<?php

namespace App\Services\WhatsApp;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Jobs\SendWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;

class WhatsAppMessageSender
{
    public function queueOutboundMessage(Conversation $conversation, string $body, int $operatorId): Message
    {
        return $this->queue($conversation, $operatorId, MessageType::Text, $body);
    }

    /** @param array<string, string> $parameters */
    public function queueOutboundTemplate(
        Conversation $conversation,
        string $name,
        string $language,
        int $operatorId,
        array $parameters = [],
        ?int $reopeningForMessageId = null,
    ): Message {
        return $this->queue(
            $conversation,
            $operatorId,
            MessageType::Template,
            "Plantilla de WhatsApp: {$name} ({$language})",
            [
                'whatsapp_template_name' => $name,
                'whatsapp_template_language' => $language,
                'whatsapp_template_parameters' => $parameters === [] ? null : $parameters,
                'reopening_for_message_id' => $reopeningForMessageId,
            ],
        );
    }

    /**
     * @param array{
     *     whatsapp_template_name?: string,
     *     whatsapp_template_language?: string,
     *     whatsapp_template_parameters?: array<string, string>|null,
     *     reopening_for_message_id?: int|null,
     * } $templateFields
     */
    private function queue(
        Conversation $conversation,
        int $operatorId,
        MessageType $type,
        string $body,
        array $templateFields = [],
    ): Message {
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'contact_id' => $conversation->contact_id,
            'operator_id' => $operatorId,
            'direction' => MessageDirection::Outbound,
            'origin' => MessageOrigin::Operator,
            'type' => $type,
            'body' => $body,
            'status' => MessageStatus::Queued,
            ...$templateFields,
        ]);

        $conversation->update(['last_message_at' => now()]);

        SendWhatsappMessage::dispatch($message->id)->afterCommit();

        return $message;
    }
}
