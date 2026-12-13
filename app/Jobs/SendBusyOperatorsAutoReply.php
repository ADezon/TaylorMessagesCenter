<?php

namespace App\Jobs;

use App\Enums\ConversationLanguage;
use App\Models\Conversation;
use App\Services\AutoReplies\AutoReplyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendBusyOperatorsAutoReply implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $conversationId,
        public int $periodNumber = 1,
        public ?ConversationLanguage $language = null,
    ) {
        $this->onQueue('whatsapp-outbound');
    }

    public function handle(AutoReplyService $service): void
    {
        $conversation = Conversation::find($this->conversationId);

        if (! $conversation || $conversation->period_number !== ($this->periodNumber ?? 1) || $conversation->isClosed()) {
            return;
        }

        if ($conversation->assigned_operator_id !== null) {
            return;
        }

        $service->sendBusyOperatorsReply($conversation, $this->language ?? null);
    }
}
