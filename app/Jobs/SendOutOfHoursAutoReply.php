<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Services\AutoReplies\AutoReplyService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOutOfHoursAutoReply implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $conversationId,
    ) {
        $this->onQueue('whatsapp-outbound');
    }

    public function handle(AutoReplyService $service): void
    {
        $conversation = Conversation::find($this->conversationId);

        if (! $conversation) {
            return;
        }

        $service->sendOutOfHoursReply($conversation);
    }
}
