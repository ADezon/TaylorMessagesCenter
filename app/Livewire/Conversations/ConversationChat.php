<?php

namespace App\Livewire\Conversations;

use App\Enums\ConversationLanguage;
use App\Events\ConversationUpdated;
use App\Models\Conversation;
use App\Models\Setting;
use App\Models\Tag;
use App\Services\Conversations\ConversationAssignmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ConversationChat extends Component
{
    use AuthorizesRequests;

    public Conversation $conversation;

    #[Locked]
    public int $messageLimit = 100;

    public function mount(Conversation $conversation): void
    {
        $this->authorize('view', $conversation);

        $this->conversation = $conversation;
    }

    public function render(): View
    {
        $this->authorize('view', $this->conversation);

        $this->conversation->load('contact', 'assignedOperator', 'tags', 'latestIncomingMessage');

        $messages = $this->conversation->messages()
            ->reorder('created_at', 'desc')
            ->orderByDesc('id')
            ->with('attachment')
            ->limit($this->messageLimit + 1)
            ->get();

        return view('livewire.conversations.conversation-chat', [
            'messages' => $messages->take($this->messageLimit)->reverse(),
            'chatTimezone' => Setting::businessTimezone(),
            'hasOlderMessages' => $messages->count() > $this->messageLimit,
            'windowEndsAt' => $this->conversation->serviceWindowEndsAt(),
            'recentConversations' => $this->conversation->contact?->conversations()
                ->whereKeyNot($this->conversation->id)
                ->latest('last_message_at')
                ->limit(5)
                ->get()
                ->filter(fn (Conversation $conversation) => auth()->user()->can('view', $conversation)) ?? collect(),
            'availableTags' => auth()->user()->can('editTags', $this->conversation)
                ? Tag::query()->orderBy('name')->get(['id', 'name', 'color'])
                : collect(),
        ]);
    }

    /** @return array<string, string> */
    public function getListeners(): array
    {
        return [
            'echo-private:conversations,NewIncomingMessage' => 'refreshIncoming',
        ];
    }

    /** @param array{conversation_id: int} $event */
    public function refreshIncoming(array $event): void
    {
        if ($event['conversation_id'] !== $this->conversation->id || auth()->user()->cannot('view', $this->conversation)) {
            $this->skipRender();
        }
    }

    #[On('message-sent')]
    public function refreshAfterReply(): void
    {
        $this->dispatch('conversation-changed');
    }

    public function loadOlderMessages(): void
    {
        $this->authorize('view', $this->conversation);

        $this->messageLimit += 100;
    }

    /** @param list<int> $messageIds */
    public function markMessagesRead(array $messageIds): void
    {
        $this->authorize('view', $this->conversation);

        Validator::make(
            ['messages' => $messageIds],
            ['messages' => ['list', 'max:100'], 'messages.*' => ['integer']],
        )->validate();

        $marked = $this->conversation->unreadMessages()
            ->whereKey($messageIds)
            ->update(['read_at' => now()]);

        if ($marked > 0) {
            ConversationUpdated::dispatch($this->conversation->id);
            $this->dispatch('conversation-changed');
        }
    }

    public function markLanguage(?string $language): void
    {
        $this->authorize('markLanguage', $this->conversation);

        $data = Validator::make(
            ['language' => $language === '' ? null : $language],
            ['language' => ['nullable', Rule::enum(ConversationLanguage::class)]],
        )->validate();

        app(ConversationAssignmentService::class)->markLanguage(
            auth()->user(),
            $this->conversation,
            $data['language'] === null ? null : ConversationLanguage::from($data['language']),
        );

        $this->conversation->refresh();
        $this->dispatch('conversation-changed');
    }

    public function setTag(int $tagId, bool $assigned): void
    {
        app(ConversationAssignmentService::class)->setTag(auth()->user(), $this->conversation, $tagId, $assigned);

        $this->resetErrorBag('tag');
        $this->dispatch('conversation-changed');
    }

    public function closeConversation(): void
    {
        $this->authorize('close', $this->conversation);

        app(ConversationAssignmentService::class)->close($this->conversation, auth()->user());

        $this->conversation->refresh();
        $this->dispatch('conversation-changed');
    }

    public function reopenClosedConversation(ConversationAssignmentService $assignments): void
    {
        $this->conversation = $assignments->reopenClosed($this->conversation, auth()->user());

        $this->resetValidation('reopenClosed');
        $this->dispatch('chat-reopened', conversationId: $this->conversation->id);
    }

    public function takeConversation(): void
    {
        $this->authorize('take', $this->conversation);

        app(ConversationAssignmentService::class)->take(auth()->user(), $this->conversation);

        $this->conversation->refresh();
        $this->dispatch('chat-taken', conversationId: $this->conversation->id);
    }

    public function releaseConversation(): void
    {
        $this->authorize('release', $this->conversation);

        app(ConversationAssignmentService::class)->release(auth()->user(), $this->conversation);

        $this->conversation->refresh();
        $this->dispatch('conversation-changed');
    }
}
