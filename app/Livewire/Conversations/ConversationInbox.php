<?php

namespace App\Livewire\Conversations;

use App\Enums\ConversationLanguage;
use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Services\Conversations\ConversationAssignmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Bandeja')]
class ConversationInbox extends Component
{
    use AuthorizesRequests;
    use WithoutUrlPagination;
    use WithPagination;

    #[Locked]
    public string $filter = 'mine';

    #[Locked]
    public ?int $selectedConversationId = null;

    public string $search = '';

    public string $languageFilter = '';

    public function mount(?Conversation $conversation = null): void
    {
        if (! $conversation?->exists) {
            return;
        }

        $this->authorize('view', $conversation);

        $this->selectedConversationId = $conversation->id;
        $this->filter = $this->filterForConversation($conversation);
    }

    /** @return array<string, string> */
    public function getListeners(): array
    {
        return [
            'echo-private:conversations,NewIncomingConversation' => '$refresh',
            'echo-private:conversations,NewIncomingMessage' => '$refresh',
            'echo-private:conversations,ConversationTaken' => '$refresh',
            'echo-private:conversations,ConversationClosed' => '$refresh',
            'echo-private:conversations,ConversationUpdated' => '$refresh',
            'conversation-changed' => '$refresh',
        ];
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingLanguageFilter(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $search = mb_substr(trim($this->search), 0, 150);
        $language = ConversationLanguage::tryFrom($this->languageFilter);
        $selected = $this->selectedConversationId ? Conversation::find($this->selectedConversationId) : null;

        $query = $this->conversationsFor($this->filter)
            ->with('contact', 'latestMessage', 'tags')
            ->when($this->filter === 'in_progress', fn (Builder $query) => $query->with('assignedOperator'))
            ->withCount('unreadMessages')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$search.'%';

                $query->where(function (Builder $query) use ($pattern): void {
                    $query->whereHas('contact', fn (Builder $contact) => $contact
                        ->whereLike('display_name', $pattern)
                        ->orWhereLike('profile_name', $pattern)
                        ->orWhereLike('phone_number', $pattern))
                        ->orWhereLike('title', $pattern)
                        ->orWhereHas('latestMessage', fn (Builder $message) => $message->whereLike('body', $pattern));
                });
            })
            ->when($language, fn (Builder $query, ConversationLanguage $language) => $query->forLanguage($language))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        return view('livewire.conversations.conversation-inbox', [
            'conversations' => $this->filter === 'closed' ? $query->simplePaginate(25) : $query->get(),
            'selectedConversation' => $selected && auth()->user()->can('view', $selected) ? $selected : null,
        ]);
    }

    #[Computed]
    public function canViewInProgress(): bool
    {
        return auth()->user()->isAdmin() || auth()->user()->isSupervisor();
    }

    #[Computed]
    public function canViewOutOfHours(): bool
    {
        $user = auth()->user();

        return $user->isAdmin() || $user->isSupervisor() || $user->isOperator();
    }

    #[Computed]
    public function pendingCount(): int
    {
        return $this->conversationsFor('pending')->count();
    }

    #[Computed]
    public function myChatsCount(): int
    {
        return $this->conversationsFor('mine')->count();
    }

    #[Computed]
    public function outOfHoursCount(): int
    {
        return $this->conversationsFor('out_of_hours')->count();
    }

    public function openConversation(int $conversationId): void
    {
        $conversation = Conversation::findOrFail($conversationId);

        $this->authorize('view', $conversation);

        $this->selectedConversationId = $conversation->id;
    }

    #[On('chat-back')]
    public function clearSelection(): void
    {
        $this->selectedConversationId = null;
    }

    public function takeConversation(int $conversationId): void
    {
        $conversation = Conversation::findOrFail($conversationId);

        $this->authorize('take', $conversation);

        app(ConversationAssignmentService::class)->take(auth()->user(), $conversation);

        $this->selectTakenChat($conversationId);
    }

    #[On('chat-taken')]
    public function selectTakenChat(int $conversationId): void
    {
        if ($this->conversationsFor('mine')->whereKey($conversationId)->exists()) {
            $this->selectedConversationId = $conversationId;
            $this->filter = 'mine';
        }
    }

    #[On('chat-reopened')]
    public function showReopenedChat(int $conversationId): void
    {
        if ($this->selectedConversationId !== $conversationId) {
            return;
        }

        $conversation = Conversation::findOrFail($conversationId);
        $this->authorize('view', $conversation);

        $this->filter = $this->filterForConversation($conversation);
    }

    public function setFilter(string $filter): void
    {
        if (($filter === 'in_progress' && $this->canViewInProgress) || in_array($filter, ['pending', 'mine', 'out_of_hours', 'closed'], true)) {
            $this->filter = $filter;
        }
    }

    private function filterForConversation(Conversation $conversation): string
    {
        return match (true) {
            $conversation->isClosed() => 'closed',
            $conversation->assigned_operator_id === auth()->id() => 'mine',
            $conversation->isAssigned() && $this->canViewInProgress => 'in_progress',
            $conversation->out_of_hours && $this->canViewOutOfHours() => 'out_of_hours',
            default => 'pending',
        };
    }

    /** @return Builder<Conversation> */
    private function conversationsFor(string $filter): Builder
    {
        $query = Conversation::query();
        $user = auth()->user();

        return match ($filter) {
            'in_progress' => $this->canViewInProgress
                ? $query->notClosed()->whereNotNull('assigned_operator_id')
                : $query->whereRaw('1 = 0'),
            'mine' => $query->forOperator($user->id)->notClosed(),
            'closed' => $query->where('status', ConversationStatus::Closed)
                ->when(! $user->isAdmin() && ! $user->isSupervisor(), fn (Builder $query) => $query->forOperator($user->id)),
            'out_of_hours' => $this->canViewOutOfHours()
                ? $query->notClosed()->where('out_of_hours', true)->whereNull('assigned_operator_id')
                : $query->whereRaw('1 = 0'),
            default => $query->pending()->where('out_of_hours', false),
        };
    }
}
