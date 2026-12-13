<?php

namespace App\Services\WhatsApp;

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Jobs\SendWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class WhatsAppMessageSender
{
    public const int MAX_ATTACHMENT_KILOBYTES = 12 * 1024;

    public const array ATTACHMENT_TYPES = [
        'image/jpeg' => MessageType::Image,
        'image/png' => MessageType::Image,
        'video/mp4' => MessageType::Video,
        'video/3gpp' => MessageType::Video,
        'audio/aac' => MessageType::Audio,
        'audio/amr' => MessageType::Audio,
        'audio/mp4' => MessageType::Audio,
        'audio/mpeg' => MessageType::Audio,
        'audio/ogg' => MessageType::Audio,
        'application/pdf' => MessageType::Document,
        'text/plain' => MessageType::Document,
        'application/msword' => MessageType::Document,
        'application/vnd.ms-excel' => MessageType::Document,
        'application/vnd.ms-powerpoint' => MessageType::Document,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => MessageType::Document,
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => MessageType::Document,
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => MessageType::Document,
    ];

    public function queueOutboundMessage(Conversation $conversation, string $body, int $operatorId): Message
    {
        return $this->queue($conversation, $operatorId, MessageType::Text, $body);
    }

    public function queueOutboundAttachment(
        Conversation $conversation,
        UploadedFile $file,
        MessageType $type,
        string $caption,
        int $operatorId,
    ): Message {
        $disk = Storage::disk('local');
        $path = $file->storeAs('whatsapp/outbound', (string) Str::uuid(), 'local');

        if ($path === false || ! $disk->exists($path)) {
            throw new RuntimeException('Could not store the outbound WhatsApp attachment.');
        }

        try {
            $message = DB::transaction(function () use ($conversation, $file, $type, $caption, $operatorId, $path, $disk): Message {
                $message = $this->createMessage($conversation, $operatorId, $type, $caption === '' ? null : $caption);

                $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                $name = preg_replace('/[\x00-\x1F\x7F"]/', '_', $name);
                $message->attachment()->create([
                    'disk' => 'local',
                    'path' => $path,
                    'original_filename' => Str::limit($name ?: 'adjunto', 200, ''),
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'sha256' => hash_file('sha256', $disk->path($path)),
                ]);

                return $message;
            });
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        SendWhatsappMessage::dispatch($message->id)->afterCommit();

        return $message;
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
        $message = $this->createMessage($conversation, $operatorId, $type, $body, $templateFields);

        SendWhatsappMessage::dispatch($message->id)->afterCommit();

        return $message;
    }

    /**
     * @param array{
     *     whatsapp_template_name?: string,
     *     whatsapp_template_language?: string,
     *     whatsapp_template_parameters?: array<string, string>|null,
     *     reopening_for_message_id?: int|null,
     * } $templateFields
     */
    private function createMessage(
        Conversation $conversation,
        int $operatorId,
        MessageType $type,
        ?string $body,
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

        return $message;
    }
}
