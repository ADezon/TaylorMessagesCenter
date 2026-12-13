<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Attachments\AttachmentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class DownloadWhatsappMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(
        public int $messageId,
    ) {
        $this->onQueue('media');
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->messageId))->dontRelease()->expireAfter(90)];
    }

    public function handle(AttachmentService $service): void
    {
        $message = Message::find($this->messageId);

        if (! $message || $message->whatsapp_media_id === null) {
            return;
        }

        if (! $message->attachment()->exists()) {
            $service->downloadMedia($message);
        }

        if ($message->error_code === Message::MEDIA_DOWNLOAD_FAILED) {
            $message->update(['error_code' => null]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Message::query()->whereKey($this->messageId)
            ->whereNotNull('whatsapp_media_id')
            ->whereDoesntHave('attachment')
            ->update(['error_code' => Message::MEDIA_DOWNLOAD_FAILED]);
    }
}
