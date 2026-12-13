<?php

namespace App\Jobs;

use App\Enums\ConversationLanguage;
use App\Models\Conversation;
use App\Services\AutoReplies\AutoReplyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOutOfHoursAutoReply implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $conversationId,
        public int $periodNumber = 1,
        public ?ConversationLanguage $language = null,
        public ?int $closing = null,
        public ?int $receivedAt = null,
    ) {
        $this->onQueue('whatsapp-outbound');
    }

    public function handle(AutoReplyService $service): void
    {
        $conversation = Conversation::find($this->conversationId);

        if (! $conversation || $conversation->period_number !== ($this->periodNumber ?? 1) || $conversation->isClosed()) {
            return;
        }

        if (isset($this->receivedAt) && $this->receivedAt <= now()->subHours(24)->timestamp) {
            return;
        }

        $service->sendOutOfHoursReply($conversation, $this->language ?? null, $this->closing ?? null);
    }
}
