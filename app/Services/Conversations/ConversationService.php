<?php

namespace App\Services\Conversations;

use App\Enums\ConversationLanguage;
use App\Enums\ConversationLanguageSource;
use App\Enums\ConversationStatus;
use App\Events\NewIncomingConversation;
use App\Jobs\CheckUnassignedConversationTimeout;
use App\Jobs\SendOutOfHoursAutoReply;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationStarterTemplate;
use App\Models\User;
use App\Services\AutoReplies\AutoReplyService;
use App\Services\BusinessHours\BusinessHoursService;
use App\Services\WhatsApp\WhatsAppMessageSender;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ConversationService
{
    public function __construct(
        private BusinessHoursService $businessHours,
        private AutoReplyService $autoReply,
        private ConversationAssignmentService $assignments,
        private WhatsAppMessageSender $sender,
    ) {}

    public function resolveConversation(Contact $contact, ?CarbonInterface $receivedAt = null): Conversation
    {
        return DB::transaction(function () use ($contact, $receivedAt) {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $openConversation = $contact->openConversations()->lockForUpdate()->first();

            if ($openConversation) {
                $openConversation->update(['last_message_at' => now()]);

                return $openConversation;
            }

            $isOpen = $this->businessHours->isOpenAt($receivedAt ?? now());

            $conversation = Conversation::create([
                'contact_id' => $contact->id,
                'status' => $isOpen ? ConversationStatus::Pending : ConversationStatus::OutOfHours,
                'source' => 'whatsapp',
                'started_at' => now(),
                'last_message_at' => now(),
                'out_of_hours' => ! $isOpen,
                'started_out_of_hours' => ! $isOpen,
            ]);

            NewIncomingConversation::dispatch($conversation);

            if (! $isOpen) {
                if ($receivedAt === null || $receivedAt->greaterThan(now()->subHours(24))) {
                    SendOutOfHoursAutoReply::dispatch($conversation->id)->afterCommit();
                }
            } else {
                $delay = $this->autoReply->getAutoReplyDelay();
                CheckUnassignedConversationTimeout::dispatch($conversation->id)
                    ->delay(now()->addSeconds($delay))
                    ->afterCommit();
            }

            return $conversation;
        });
    }

    public function startOutboundConversation(Contact $contact, User $operator, ?int $templateId): Conversation
    {
        return DB::transaction(function () use ($contact, $operator, $templateId): Conversation {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $existing = $contact->openConversations()->lockForUpdate()->first();

            if ($existing !== null) {
                return $existing;
            }

            $template = ConversationStarterTemplate::forSending($templateId);

            $conversation = $contact->conversations()->create([
                'status' => ConversationStatus::Pending,
                'source' => 'whatsapp',
                'started_at' => now(),
                'last_message_at' => now(),
            ]);

            $this->assignments->take($operator, $conversation);
            $this->sender->queueOutboundTemplate($conversation, $template->name, $template->language, $operator->id);

            return $conversation->refresh();
        }, attempts: 3);
    }

    public function updateLanguageFromInboundMessage(
        Conversation $conversation,
        ?ConversationLanguage $textLanguage,
        ?ConversationLanguage $prefixLanguage,
    ): void {
        if ($conversation->manual_language !== null) {
            return;
        }

        if ($textLanguage !== null) {
            $conversation->update([
                'detected_language' => $textLanguage,
                'detected_language_source' => ConversationLanguageSource::Text,
            ]);

            return;
        }

        if ($conversation->detected_language === null && $prefixLanguage !== null) {
            $conversation->update([
                'detected_language' => $prefixLanguage,
                'detected_language_source' => ConversationLanguageSource::PhonePrefix,
            ]);
        }
    }

    public function updateAfterInboundMessage(Conversation $conversation, ?CarbonInterface $receivedAt = null): void
    {
        if ($conversation->status === ConversationStatus::Pending) {
            return;
        }

        if ($conversation->status === ConversationStatus::OutOfHours
            && ! $conversation->isAssigned()
            && $this->businessHours->isOpenAt($receivedAt ?? now())) {
            $conversation->update([
                'status' => ConversationStatus::Pending,
                'out_of_hours' => false,
                'last_message_at' => now(),
            ]);

            return;
        }

        if ($conversation->status !== ConversationStatus::Closed && $conversation->status !== ConversationStatus::OutOfHours) {
            $conversation->update([
                'status' => ConversationStatus::WaitingAgent,
                'last_message_at' => now(),
            ]);
        }
    }
}
