<?php

namespace App\Jobs;

use App\Models\Contact;
use App\Models\Message;
use App\Models\Tag;
use App\Models\WhatsAppWebhookEvent;
use App\Services\Conversations\ConversationService;
use App\Services\Messages\MessageService;
use App\Services\WhatsApp\ConversationLanguageDetector;
use App\Services\WhatsApp\WhatsAppWebhookParser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

class ProcessWhatsappWebhookEvent implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $webhookEventId,
    ) {
        $this->onQueue('whatsapp-webhooks');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new WithoutOverlapping((string) $this->webhookEventId),
        ];
    }

    public function handle(
        WhatsAppWebhookParser $parser,
        ConversationService $conversationService,
        MessageService $messageService,
        ConversationLanguageDetector $languageDetector = new ConversationLanguageDetector,
    ): void {
        $event = WhatsAppWebhookEvent::find($this->webhookEventId);

        if (! $event) {
            return;
        }

        if ($event->isProcessed()) {
            return;
        }

        try {
            $payload = json_decode($event->payload_json, true);

            if (! $payload) {
                $event->update(['processed_at' => now()]);

                return;
            }

            $parsed = $parser->parse($payload);

            foreach ($parsed['messages'] as $parsedMessage) {
                $whatsappMessageId = $parsedMessage['id'];

                if ($whatsappMessageId !== '' && Message::where('whatsapp_message_id', $whatsappMessageId)->exists()) {
                    continue;
                }

                $from = $parsedMessage['from'];
                $contact = $this->findContact($from);
                $manualLanguage = $contact?->conversations()->first(['manual_language'])?->manual_language;
                $textLanguage = $manualLanguage === null ? $languageDetector->detect($parsedMessage['body']) : null;
                $prefixLanguage = $languageDetector->fromPhonePrefix($from);

                DB::transaction(function () use ($parsedMessage, $conversationService, $messageService, $from, $contact, $textLanguage, $prefixLanguage, $event, $parser): void {
                    // A deletion can remove just one sender from a batch while the job is running.
                    $current = WhatsAppWebhookEvent::query()->lockForUpdate()->find($event->id);
                    if (! $current || ($current->payload_json !== $event->payload_json
                        && ! in_array($parsedMessage, $parser->parse(json_decode($current->payload_json, true))['messages'], true))) {
                        return;
                    }

                    $contact ??= $this->findContact($from);

                    if (! $contact) {
                        $contact = Contact::create([
                            'whatsapp_id' => $from,
                            'phone_number' => $from,
                            'display_name' => $parsedMessage['profile_name'],
                            'profile_name' => $parsedMessage['profile_name'],
                            'first_seen_at' => now(),
                            'last_seen_at' => now(),
                        ]);

                        $this->assignDefaultTag($contact);
                    } else {
                        $contact->update([
                            'last_seen_at' => now(),
                            'profile_name' => $parsedMessage['profile_name'] ?? $contact->profile_name,
                        ]);
                    }

                    $conversation = $conversationService->resolveConversation(
                        $contact,
                        $messageService->receivedAt($parsedMessage['timestamp']),
                        $textLanguage,
                    );

                    $message = $messageService->createInboundMessage(
                        $conversation,
                        $contact,
                        $parsedMessage,
                    );

                    if ($message) {
                        $conversationService->updateLanguageFromInboundMessage($conversation, $textLanguage, $prefixLanguage);
                        $conversationService->updateAfterInboundMessage($conversation, $message->received_at);

                        if ($message->whatsapp_media_id !== null) {
                            DownloadWhatsappMedia::dispatch($message->id)->afterCommit();
                        }
                    }
                }, attempts: 3);
            }

            foreach ($parsed['statuses'] as $parsedStatus) {
                $messageService->updateStatus(
                    $parsedStatus['id'],
                    $parsedStatus['status'],
                );
            }

            $event->update(['processed_at' => now()]);
        } catch (\Throwable $e) {
            $event->update([
                'failed_at' => now(),
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function findContact(string $phoneNumber): ?Contact
    {
        $alternate = str_starts_with($phoneNumber, '+') ? substr($phoneNumber, 1) : '+'.$phoneNumber;

        return Contact::whereIn('phone_number', [$phoneNumber, $alternate])
            ->orderByRaw('phone_number = ? desc', [$phoneNumber])
            ->first();
    }

    private function assignDefaultTag(Contact $contact): void
    {
        try {
            $clienteTag = Tag::query()->firstOrCreate(
                ['slug' => 'cliente'],
                ['name' => 'Cliente'],
            );
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }

            $clienteTag = Tag::where('slug', 'cliente')->firstOrFail();
        }

        $contact->tags()->syncWithoutDetaching([$clienteTag->id]);
    }
}
