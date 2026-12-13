<?php

namespace App\Jobs;

use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Events\MessageFailed;
use App\Events\MessageSent;
use App\Models\Message;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;

class SendWhatsappMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $messageId,
    ) {
        $this->onQueue('whatsapp-outbound');
    }

    public function handle(WhatsAppClient $client): void
    {
        $message = Message::find($this->messageId);

        if (! $message) {
            return;
        }

        $claimed = Message::whereKey($message->id)
            ->where('status', MessageStatus::Queued)
            ->update(['status' => MessageStatus::Sending]);

        if ($claimed === 0) {
            return;
        }

        try {
            if ($message->origin === MessageOrigin::System && $message->conversation_period_id !== null) {
                $this->markFailed($message, 'period_ended', 'El chat se reabrió antes del envío automático.');

                return;
            }

            if ($message->type === MessageType::Template) {
                if ($message->whatsapp_template_name === null || $message->whatsapp_template_language === null) {
                    $this->markFailed($message, 'invalid_template', 'No se ha guardado el nombre o idioma de la plantilla.');

                    return;
                }

                if ($message->reopening_for_message_id !== null && $this->reopeningWasSuperseded($message)) {
                    $this->markFailed($message, 'reopening_superseded', 'La conversación se actualizó antes del envío.');

                    return;
                }

                $response = $client->sendTemplate(
                    $message->contact->phone_number,
                    $message->whatsapp_template_name,
                    $message->whatsapp_template_language,
                    $message->whatsapp_template_parameters ?? [],
                );
            } elseif ($message->type === MessageType::Text) {
                $response = $client->sendMessage($message->contact->phone_number, $message->body ?? '');
            } else {
                $attachment = $message->attachment;

                if ($attachment === null) {
                    $this->markFailed($message, 'missing_attachment', 'No se encontró el archivo adjunto.');

                    return;
                }

                $mediaId = $client->uploadMedia($attachment)->throw()->json('id');

                if (! is_string($mediaId) || $mediaId === '') {
                    $this->markFailed($message, 'invalid_media', 'WhatsApp no devolvió el identificador del archivo.');

                    return;
                }

                $attachment->update(['whatsapp_media_id' => $mediaId]);
                $message->whatsapp_media_id = $mediaId;
                $response = $client->sendMedia(
                    $message->contact->phone_number,
                    $message->type,
                    $mediaId,
                    $message->body,
                    $attachment->original_filename,
                );
            }

            if ($response->successful()) {
                $whatsappId = $response->json('messages.0.id');

                $message->update([
                    'status' => MessageStatus::Sent,
                    'whatsapp_message_id' => $whatsappId,
                    'sent_at' => now(),
                ]);

                MessageSent::dispatch($message);
            } else {
                $this->markFailed($message, (string) $response->status(), $response->body());
            }
        } catch (RequestException $e) {
            $this->markFailed($message, (string) $e->response->status(), $e->getMessage());
        } catch (\Exception $e) {
            $this->markFailed($message, 'network', $e->getMessage());
        }
    }

    private function reopeningWasSuperseded(Message $message): bool
    {
        $conversation = $message->conversation;

        return $message->conversation_period_id !== null
            || $conversation->isClosed()
            || $conversation->latestIncomingMessage?->id !== $message->reopening_for_message_id
            || $conversation->serviceWindowEndsAt()?->isFuture() === true;
    }

    private function markFailed(Message $message, string $code, string $error): void
    {
        $message->update([
            'status' => MessageStatus::Failed,
            'error_code' => $code,
            'error_message' => mb_substr($error, 0, 500),
            'failed_at' => now(),
        ]);

        MessageFailed::dispatch($message);
    }
}
