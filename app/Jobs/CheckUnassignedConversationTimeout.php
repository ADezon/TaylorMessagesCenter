<?php

namespace App\Jobs;

use App\Enums\ConversationLanguage;
use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Services\AutoReplies\AutoReplyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CheckUnassignedConversationTimeout implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $conversationId,
        public int $periodNumber = 1,
        public ?ConversationLanguage $language = null,
    ) {
        $this->onQueue('default');
    }

    public function handle(AutoReplyService $service): void
    {
        $conversation = Conversation::find($this->conversationId);

        if (! $conversation || $conversation->period_number !== ($this->periodNumber ?? 1) || $conversation->isClosed()) {
            return;
        }

        if ($conversation->status !== ConversationStatus::Pending) {
            return;
        }

        if ($conversation->assigned_operator_id !== null) {
            return;
        }

        SendBusyOperatorsAutoReply::dispatch($this->conversationId, $conversation->period_number, $this->language ?? null);
    }
}
