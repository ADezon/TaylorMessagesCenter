<?php

namespace App\Services\AutoReplies;

use App\Enums\ConversationLanguage;
use App\Enums\ConversationLanguageSource;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Jobs\SendWhatsappMessage;
use App\Models\AutoReplyRule;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\BusinessHours\BusinessHoursService;
use Illuminate\Support\Facades\DB;

class AutoReplyService
{
    public function __construct(private BusinessHoursService $businessHours) {}

    public function sendOutOfHoursReply(
        Conversation $conversation,
        ?ConversationLanguage $language = null,
        ?int $closing = null,
    ): ?Message {
        return $this->send($conversation, 'out_of_hours', $language, $closing);
    }

    public function sendBusyOperatorsReply(Conversation $conversation, ?ConversationLanguage $language = null): ?Message
    {
        return $this->send($conversation, 'operators_busy', $language);
    }

    private function send(
        Conversation $conversation,
        string $key,
        ?ConversationLanguage $language,
        ?int $closing = null,
    ): ?Message {
        return DB::transaction(function () use ($conversation, $key, $language, $closing): ?Message {
            // Several inbound messages can enqueue jobs before the first reply is recorded.
            $chat = Conversation::query()->whereKey($conversation->id)
                ->where('period_number', $conversation->period_number)->notClosed()->lockForUpdate()->first();
            if (! $chat) {
                return null;
            }

            $outside = $key === 'out_of_hours';
            if ($outside && $chat->alreadyRepliedSinceClosing($closing)) {
                return null;
            }
            if (! $outside && ($chat->isAssigned() || $chat->status !== ConversationStatus::Pending
                || $chat->busy_auto_reply_sent_at !== null
                || ! $this->businessHours->isOpenAt(now()))) {
                return null;
            }

            $rule = AutoReplyRule::where('key', $key)->where('enabled', true)->first();
            if (! $rule) {
                return null;
            }

            // New jobs carry the language of the triggering text, even when the thread has older detections.
            $preferred = $chat->contact->language ?? $chat->manual_language ?? $language
                ?? ($chat->detected_language_source === ConversationLanguageSource::Text ? $chat->detected_language : null)
                ?? ConversationLanguage::English;
            $message = Message::create([
                'conversation_id' => $chat->id,
                'contact_id' => $chat->contact_id,
                'operator_id' => null,
                'direction' => MessageDirection::Outbound,
                'origin' => MessageOrigin::System,
                'type' => MessageType::Text,
                'body' => $rule->bodyFor($preferred),
                'status' => MessageStatus::Queued,
            ]);

            $timestamp = $outside ? 'out_of_hours_auto_reply_sent_at' : 'busy_auto_reply_sent_at';
            $chat->update([$timestamp => now()]);
            SendWhatsappMessage::dispatch($message->id)->afterCommit();

            return $message;
        }, attempts: 3);
    }

    public function getAutoReplyDelay(): int
    {
        return AutoReplyRule::where('key', 'operators_busy')->value('delay_seconds') ?? 300;
    }
}
