<?php

namespace App\Services\AutoReplies;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Jobs\SendWhatsappMessage;
use App\Models\AutoReplyRule;
use App\Models\Conversation;
use App\Models\Message;

class AutoReplyService
{
    public function sendOutOfHoursReply(Conversation $conversation): ?Message
    {
        if ($conversation->out_of_hours_auto_reply_sent_at !== null) {
            return null;
        }

        $rule = AutoReplyRule::where('key', 'out_of_hours')->where('enabled', true)->first();

        if (! $rule) {
            return null;
        }

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'contact_id' => $conversation->contact_id,
            'operator_id' => null,
            'direction' => MessageDirection::Outbound,
            'origin' => MessageOrigin::System,
            'type' => MessageType::Text,
            'body' => $rule->message_body,
            'status' => MessageStatus::Queued,
        ]);

        $conversation->update(['out_of_hours_auto_reply_sent_at' => now()]);

        SendWhatsappMessage::dispatch($message->id);

        return $message;
    }

    public function sendBusyOperatorsReply(Conversation $conversation): ?Message
    {
        if ($conversation->busy_auto_reply_sent_at !== null) {
            return null;
        }

        $rule = AutoReplyRule::where('key', 'operators_busy')->where('enabled', true)->first();

        if (! $rule) {
            return null;
        }

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'contact_id' => $conversation->contact_id,
            'operator_id' => null,
            'direction' => MessageDirection::Outbound,
            'origin' => MessageOrigin::System,
            'type' => MessageType::Text,
            'body' => $rule->message_body,
            'status' => MessageStatus::Queued,
        ]);

        $conversation->update(['busy_auto_reply_sent_at' => now()]);

        SendWhatsappMessage::dispatch($message->id);

        return $message;
    }

    public function getAutoReplyDelay(): int
    {
        $rule = AutoReplyRule::where('key', 'operators_busy')->first();

        return $rule?->delay_seconds ?? 300;
    }
}
