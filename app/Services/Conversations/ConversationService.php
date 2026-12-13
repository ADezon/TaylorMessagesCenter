<?php

namespace App\Services\Conversations;

use App\Enums\ConversationLanguage;
use App\Enums\ConversationLanguageSource;
use App\Enums\ConversationStatus;
use App\Enums\OperatorStatus;
use App\Events\ConversationUpdated;
use App\Events\NewIncomingConversation;
use App\Jobs\CheckUnassignedConversationTimeout;
use App\Jobs\SendOutOfHoursAutoReply;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationStarterTemplate;
use App\Models\User;
use App\Services\AutoReplies\AutoReplyService;
use App\Services\BusinessHours\BusinessHoursService;
use App\Services\Dashboard\OperatorPresence;
use App\Services\WhatsApp\WhatsAppMessageSender;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ConversationService
{
    public function __construct(
        private BusinessHoursService $businessHours,
        private AutoReplyService $autoReply,
        private ConversationAssignmentService $assignments,
        private WhatsAppMessageSender $sender,
        private OperatorPresence $presence,
    ) {}

    public function resolveConversation(
        Contact $contact,
        ?CarbonInterface $receivedAt = null,
        ?ConversationLanguage $textLanguage = null,
    ): Conversation {
        return DB::transaction(function () use ($contact, $receivedAt, $textLanguage) {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $conversation = $contact->conversations()->lockForUpdate()->first();

            $at = $receivedAt ?? now();
            $isOpen = $this->businessHours->isOpenAt($at);
            $replyLanguage = $textLanguage ?? ConversationLanguage::English;

            if ($conversation && ! $conversation->isClosed()) {
                $conversation->update(['last_message_at' => now()]);
                if (! $isOpen) {
                    $this->scheduleOutsideHoursReply($conversation, $at, $replyLanguage);
                }

                return $conversation;
            }

            if ($conversation) {
                $operator = $isOpen ? $this->availablePreviousOperator($conversation) : null;
                $this->assignments->startPeriod($conversation, $operator, outOfHours: ! $isOpen);
                $conversation->update(['last_message_at' => now()]);
                ConversationUpdated::dispatch($conversation->id);
            } else {
                $conversation = $contact->conversations()->create([
                    'status' => $isOpen ? ConversationStatus::Pending : ConversationStatus::OutOfHours,
                    'source' => 'whatsapp',
                    'started_at' => now(),
                    'last_message_at' => now(),
                    'out_of_hours' => ! $isOpen,
                    'started_out_of_hours' => ! $isOpen,
                ]);
            }

            NewIncomingConversation::dispatch($conversation);

            if (! $isOpen) {
                $this->scheduleOutsideHoursReply($conversation, $at, $replyLanguage);
            } elseif (! $conversation->isAssigned()) {
                $delay = $this->autoReply->getAutoReplyDelay();
                CheckUnassignedConversationTimeout::dispatch($conversation->id, $conversation->period_number, $replyLanguage)
                    ->delay(now()->addSeconds($delay))
                    ->afterCommit();
            }

            return $conversation;
        });
    }

    private function scheduleOutsideHoursReply(Conversation $conversation, CarbonInterface $at, ConversationLanguage $language): void
    {
        if ($at->lessThanOrEqualTo(now()->subHours(24))) {
            return;
        }

        $closing = $this->businessHours->lastClosingAt($at)?->timestamp;
        if ($conversation->alreadyRepliedSinceClosing($closing)) {
            return;
        }

        SendOutOfHoursAutoReply::dispatch(
            $conversation->id, $conversation->period_number, $language, $closing, $at->timestamp,
        )->afterCommit();
    }

    private function availablePreviousOperator(Conversation $conversation): ?User
    {
        $id = $conversation->assigned_operator_id ?? $conversation->assignments()->latest('id')->value('operator_id');
        if (! $id || ! $this->presence->forUsers([$id])[$id]['active']) {
            return null;
        }

        $user = User::with('operatorStatus')->find($id);

        return $user?->isOperator() && $user->operatorStatus?->status === OperatorStatus::Available ? $user : null;
    }

    public function startOutboundConversation(Contact $contact, User $operator, ?int $templateId): Conversation
    {
        return DB::transaction(function () use ($contact, $operator, $templateId): Conversation {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $conversation = $contact->conversations()->lockForUpdate()->first();

            if ($conversation && ! $conversation->isClosed()) {
                return $conversation;
            }

            if ($conversation) {
                Gate::forUser($operator)->authorize('reopenClosed', $conversation);
            }
            $template = ConversationStarterTemplate::forSending($templateId);

            if ($conversation) {
                $this->assignments->startPeriod($conversation, $operator, $operator);
                $conversation->update(['last_message_at' => now()]);
                ConversationUpdated::dispatch($conversation->id);
            } else {
                $conversation = $contact->conversations()->create([
                    'status' => ConversationStatus::Pending,
                    'source' => 'whatsapp',
                    'started_at' => now(),
                    'last_message_at' => now(),
                ]);
                $this->assignments->take($operator, $conversation);
            }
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
