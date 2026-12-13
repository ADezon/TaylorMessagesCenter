<?php

namespace App\Services\Conversations;

use App\Enums\ConversationLanguage;
use App\Enums\ConversationStatus;
use App\Events\ConversationClosed;
use App\Events\ConversationTaken;
use App\Events\ConversationUpdated;
use App\Exceptions\ConversationAlreadyAssignedException;
use App\Models\Conversation;
use App\Models\ConversationAssignment;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ConversationAssignmentService
{
    public function take(User $operator, int|Conversation $conversationId): Conversation
    {
        return DB::transaction(function () use ($operator, $conversationId): Conversation {
            $conversation = $this->lockConversation($conversationId);

            if ($conversation->isClosed()) {
                throw new ConversationAlreadyAssignedException('Cannot take a closed conversation.');
            }

            if ($conversation->isAssigned()) {
                throw new ConversationAlreadyAssignedException('Conversation is already assigned to another operator.');
            }

            $conversation->update([
                'assigned_operator_id' => $operator->id,
                'status' => ConversationStatus::Assigned,
                'assigned_at' => now(),
            ]);

            ConversationAssignment::create([
                'conversation_id' => $conversation->id,
                'operator_id' => $operator->id,
                'assigned_by' => $operator->id,
                'assigned_at' => now(),
            ]);

            ConversationTaken::dispatch($conversation);

            return $conversation;
        });
    }

    public function release(User $operator, int|Conversation $conversationId): Conversation
    {
        return DB::transaction(function () use ($operator, $conversationId): Conversation {
            $conversation = $this->lockConversation($conversationId);

            if ($conversation->isClosed()) {
                throw new ConversationAlreadyAssignedException('Cannot release a closed conversation.');
            }

            if ($conversation->assigned_operator_id !== $operator->id) {
                throw new ConversationAlreadyAssignedException('You cannot release a conversation that is not assigned to you.');
            }

            $conversation->update([
                'assigned_operator_id' => null,
                'status' => ConversationStatus::Pending,
                'assigned_at' => null,
                'out_of_hours' => false,
            ]);

            $lastAssignment = ConversationAssignment::where('conversation_id', $conversation->id)
                ->where('operator_id', $operator->id)
                ->whereNull('released_at')
                ->whereNull('closed_at')
                ->latest()
                ->first();

            if ($lastAssignment) {
                $lastAssignment->update(['released_at' => now()]);
            }

            ConversationUpdated::dispatch($conversation->id);

            return $conversation;
        });
    }

    public function markLanguage(User $operator, Conversation $conversation, ?ConversationLanguage $language): void
    {
        DB::transaction(function () use ($operator, $conversation, $language): void {
            $contact = $conversation->contact()->lockForUpdate()->firstOrFail();
            $conversation = $this->lockConversation($conversation);
            Gate::forUser($operator)->authorize('markLanguage', $conversation);

            $conversation->update(['manual_language' => $language]);
            $contact->update(['language' => $language]);

            if ($conversation->wasChanged('manual_language') || $contact->wasChanged('language')) {
                ConversationUpdated::dispatch($conversation->id);
            }
        });
    }

    public function setTag(User $operator, Conversation $conversation, int $tagId, bool $assigned): void
    {
        DB::transaction(function () use ($operator, $conversation, $tagId, $assigned): void {
            $conversation = $this->lockConversation($conversation);
            Gate::forUser($operator)->authorize('editTags', $conversation);

            if (Tag::query()->sharedLock()->find($tagId, ['id']) === null) {
                throw ValidationException::withMessages(['tag' => 'Esta etiqueta ya no está disponible.']);
            }

            $tags = $conversation->tags();
            $changed = $assigned
                ? $tags->syncWithoutDetaching([$tagId])['attached'] !== []
                : $tags->detach($tagId) > 0;

            if ($changed) {
                ConversationUpdated::dispatch($conversation->id);
            }
        });
    }

    public function close(Conversation $conversation, User $closedBy): Conversation
    {
        return DB::transaction(function () use ($conversation, $closedBy): Conversation {
            $conversation = $this->lockConversation($conversation);

            if ($conversation->isClosed()) {
                return $conversation;
            }

            Gate::forUser($closedBy)->authorize('close', $conversation);

            $conversation->update([
                'status' => ConversationStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $closedBy->id,
            ]);

            $lastAssignment = ConversationAssignment::where('conversation_id', $conversation->id)
                ->whereNull('released_at')
                ->whereNull('closed_at')
                ->latest()
                ->first();

            if ($lastAssignment) {
                $lastAssignment->update(['closed_at' => now()]);
            }

            ConversationClosed::dispatch($conversation);

            return $conversation;
        });
    }

    public function reopenClosed(Conversation $conversation, User $operator): Conversation
    {
        return DB::transaction(function () use ($conversation, $operator): Conversation {
            $contact = $conversation->contact()->lockForUpdate()->firstOrFail();
            $conversation = $this->lockConversation($conversation);
            Gate::forUser($operator)->authorize('reopenClosed', $conversation);

            if ($contact->openConversations()->lockForUpdate()->first(['id']) !== null) {
                throw ValidationException::withMessages([
                    'reopenClosed' => 'Este contacto ya tiene una conversación abierta.',
                ]);
            }

            $reopenedAt = now();

            if ($conversation->isAssigned()) {
                $conversation->assignments()
                    ->whereNull('released_at')
                    ->whereNull('closed_at')
                    ->update(['closed_at' => $conversation->closed_at ?? $reopenedAt]);

                $conversation->assignments()->create([
                    'operator_id' => $conversation->assigned_operator_id,
                    'assigned_by' => $operator->id,
                    'assigned_at' => $reopenedAt,
                ]);
            }

            $conversation->update([
                'status' => $conversation->isAssigned() ? ConversationStatus::Assigned : ConversationStatus::Pending,
                'assigned_at' => $conversation->isAssigned() ? $reopenedAt : null,
                'closed_at' => null,
                'closed_by' => null,
                'reopened_at' => $reopenedAt,
                'started_out_of_hours' => $conversation->startedOutOfHours(),
                'out_of_hours' => false,
            ]);

            ConversationUpdated::dispatch($conversation->id);

            return $conversation;
        }, attempts: 3);
    }

    private function lockConversation(int|Conversation $conversation): Conversation
    {
        $id = $conversation instanceof Conversation ? $conversation->getKey() : $conversation;

        return Conversation::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }
}
