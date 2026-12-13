<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationAssignment;
use App\Models\Message;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Signature('whatsapp:reset-test-webhooks
    {--message-id=ABGGFlA5Fpa : WhatsApp message ID used by Meta sample payloads}
    {--phone=16315551181 : Sender phone / wa_id used by Meta sample payloads}
    {--force : Run without confirmation}')]
#[Description('Reset Meta WhatsApp sample webhook data so repeated test payloads can create a fresh inbox conversation.')]
class ResetWhatsAppTestWebhooks extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $messageId = trim((string) $this->option('message-id'));
        $phone = trim((string) $this->option('phone'));

        if ($messageId === '' && $phone === '') {
            $this->error('Provide at least --message-id or --phone.');

            return self::FAILURE;
        }

        $contactIds = $this->contactIds($phone);
        $conversationIds = $this->conversationIds($messageId, $contactIds);
        $messageIds = $this->messageIds($messageId, $phone, $contactIds, $conversationIds);
        $webhookEventIds = $this->webhookEventIds($messageId, $phone);

        $this->table(['Record type', 'Matched'], [
            ['contacts', $contactIds->count()],
            ['conversations', $conversationIds->count()],
            ['messages', $messageIds->count()],
            ['webhook_events', $webhookEventIds->count()],
        ]);

        if ($contactIds->isEmpty() && $conversationIds->isEmpty() && $messageIds->isEmpty() && $webhookEventIds->isEmpty()) {
            $this->info('No matching Meta test webhook data was found.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Delete these QA-only webhook records?', false)) {
            $this->warn('Aborted.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($contactIds, $conversationIds, $messageIds, $webhookEventIds): void {
            Attachment::whereIn('message_id', $messageIds)->delete();
            ConversationAssignment::whereIn('conversation_id', $conversationIds)->delete();
            Message::whereIn('id', $messageIds)->delete();
            Conversation::whereIn('id', $conversationIds)->delete();
            WhatsAppWebhookEvent::whereIn('id', $webhookEventIds)->delete();

            Contact::whereIn('id', $contactIds)
                ->whereDoesntHave('messages')
                ->whereDoesntHave('conversations')
                ->delete();
        });

        $this->info('Meta test webhook data reset. Send the sample payload from Meta again to create a fresh inbox conversation.');

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, int>
     */
    private function contactIds(string $phone): Collection
    {
        if ($phone === '') {
            return collect();
        }

        return Contact::where('phone_number', $phone)
            ->orWhere('whatsapp_id', $phone)
            ->pluck('id');
    }

    /**
     * @param  Collection<int, int>  $contactIds
     * @return Collection<int, int>
     */
    private function conversationIds(string $messageId, Collection $contactIds): Collection
    {
        $conversationIds = Conversation::whereIn('contact_id', $contactIds)->pluck('id');

        if ($messageId !== '') {
            $conversationIds = $conversationIds->merge(
                Message::where('whatsapp_message_id', $messageId)->pluck('conversation_id')
            );
        }

        return $conversationIds->filter()->unique()->values();
    }

    /**
     * @param  Collection<int, int>  $contactIds
     * @param  Collection<int, int>  $conversationIds
     * @return Collection<int, int>
     */
    private function messageIds(string $messageId, string $phone, Collection $contactIds, Collection $conversationIds): Collection
    {
        return Message::query()
            ->when($messageId !== '', fn ($query) => $query->orWhere('whatsapp_message_id', $messageId))
            ->when($contactIds->isNotEmpty(), fn ($query) => $query->orWhereIn('contact_id', $contactIds))
            ->when($conversationIds->isNotEmpty(), fn ($query) => $query->orWhereIn('conversation_id', $conversationIds))
            ->when($phone !== '', fn ($query) => $query->orWhere('whatsapp_message_id', 'like', '%'.$phone.'%'))
            ->pluck('id')
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    private function webhookEventIds(string $messageId, string $phone): Collection
    {
        return WhatsAppWebhookEvent::query()
            ->when($messageId !== '', fn ($query) => $query->orWhere('payload_json', 'like', '%'.$messageId.'%'))
            ->when($phone !== '', fn ($query) => $query->orWhere('payload_json', 'like', '%'.$phone.'%'))
            ->pluck('id')
            ->unique()
            ->values();
    }
}
