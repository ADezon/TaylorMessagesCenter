<?php

namespace App\Jobs;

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
    ) {
        $this->onQueue('default');
    }

    public function handle(AutoReplyService $service): void
    {
        $conversation = Conversation::find($this->conversationId);

        if (! $conversation) {
            return;
        }

        if ($conversation->status !== ConversationStatus::Pending) {
            return;
        }

        if ($conversation->assigned_operator_id !== null) {
            return;
        }

        if ($conversation->isClosed()) {
            return;
        }

        SendBusyOperatorsAutoReply::dispatch($this->conversationId);
    }
}
