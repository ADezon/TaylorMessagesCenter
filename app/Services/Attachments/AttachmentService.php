<?php

namespace App\Services\Attachments;

use App\Models\Attachment;
use App\Models\Message;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use UnexpectedValueException;

class AttachmentService
{
    public function __construct(private WhatsAppClient $client) {}

    public function downloadMedia(Message $message): ?Attachment
    {
        $mediaId = $message->whatsapp_media_id;

        if (! $mediaId) {
            return null;
        }

        $metadata = $this->client->getMediaMetadata($mediaId)->throw();
        $mediaUrl = $metadata->json('url');

        if (! is_string($mediaUrl) || $mediaUrl === '') {
            throw new UnexpectedValueException('WhatsApp did not return a media URL.');
        }

        $binary = $this->client->downloadMedia($mediaUrl)->throw();

        if (! $binary->successful()) {
            throw new RuntimeException('WhatsApp media download did not return a file.');
        }

        $mimeType = $metadata->json('mime_type') ?: $binary->header('Content-Type') ?: 'application/octet-stream';
        $extension = $this->extensionFromMime($mimeType);
        $filename = rawurlencode($mediaId).'.'.$extension;
        $body = $binary->body();

        $path = sprintf(
            'whatsapp/media/%s/%s/%d/%s',
            $message->created_at->format('Y'),
            $message->created_at->format('m'),
            $message->id,
            $filename,
        );

        return DB::transaction(function () use ($message, $mediaId, $path, $body, $metadata, $filename, $mimeType): ?Attachment {
            $current = Message::query()->lockForUpdate()->find($message->id);
            if (! $current || $current->whatsapp_media_id !== $mediaId) {
                return null;
            }

            if (! Storage::disk('local')->put($path, $body)) {
                throw new RuntimeException('Could not store WhatsApp media.');
            }

            return $current->attachment()->create([
                'disk' => 'local',
                'path' => $path,
                'original_filename' => $metadata->json('filename') ?? $filename,
                'mime_type' => $mimeType,
                'size' => strlen($body),
                'whatsapp_media_id' => $mediaId,
                'sha256' => hash('sha256', $body),
            ]);
        });
    }

    private function extensionFromMime(string $mimeType): string
    {
        return match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'audio/ogg', 'audio/ogg; codecs=opus' => 'ogg',
            'audio/mp4', 'audio/mpeg' => 'mp3',
            'video/mp4' => 'mp4',
            'application/pdf' => 'pdf',
            default => 'bin',
        };
    }
}
