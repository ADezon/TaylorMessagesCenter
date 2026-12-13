<?php

namespace App\Livewire\Conversations;

use App\Enums\ConversationLanguage;
use App\Events\ConversationUpdated;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Models\Tag;
use App\Services\Conversations\ConversationAssignmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ConversationChat extends Component
{
    use AuthorizesRequests;

    public Conversation $conversation;

    public ?string $titleDraft = null;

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

        $this->conversation->load('contact', 'assignedOperator', 'tags', 'latestIncomingMessage', 'closedBy');

        $messages = $this->conversation->messages()
            ->reorder('created_at', 'desc')
            ->orderByDesc('id')
            ->with('attachment')
            ->limit($this->messageLimit + 1)
            ->get();

        $hasOlderMessages = $messages->count() > $this->messageLimit;
        $visible = $messages->take($this->messageLimit)->reverse();

        return view('livewire.conversations.conversation-chat', [
            'timeline' => $this->timeline($visible, $hasOlderMessages),
            'chatTimezone' => Setting::businessTimezone(),
            'hasOlderMessages' => $hasOlderMessages,
            'windowEndsAt' => $this->conversation->serviceWindowEndsAt(),
            'availableTags' => auth()->user()->can('editTags', $this->conversation)
                ? Tag::query()->orderBy('name')->get(['id', 'name', 'color'])
                : collect(),
        ]);
    }

    /** @return Collection<int, Message|array{key: string, label: string, at: Carbon}> */
    private function timeline(Collection $messages, bool $hasOlderMessages): Collection
    {
        $groups = $messages->groupBy('conversation_period_id');
        $firstPeriod = $messages->first()?->conversation_period_id;
        $timeline = collect();

        if (! $hasOlderMessages || $firstPeriod !== null) {
            $periods = DB::table('conversation_periods as periods')
                ->leftJoin('users as closer', 'closer.id', '=', 'periods.closed_by')
                ->leftJoin('users as opener', 'opener.id', '=', 'periods.reopened_by')
                ->where('periods.conversation_id', $this->conversation->id)
                ->when($hasOlderMessages, fn ($query) => $query->where('periods.id', '>=', $firstPeriod))
                ->orderBy('periods.id')
                ->get(['periods.id', 'periods.closed_at', 'periods.reopened_at', 'closer.name as closer', 'opener.name as opener']);

            foreach ($periods as $period) {
                $timeline->push(...$groups->get($period->id, []));
                if ($period->closed_at) {
                    $timeline->push(['key' => 'close-'.$period->id, 'label' => 'Conversación cerrada'.($period->closer ? ' por '.$period->closer : ''), 'at' => Carbon::parse($period->closed_at)]);
                }
                if ($period->reopened_at) {
                    $timeline->push(['key' => 'reopen-'.$period->id, 'label' => 'Conversación reabierta'.($period->opener ? ' por '.$period->opener : ''), 'at' => Carbon::parse($period->reopened_at)]);
                }
            }
        }

        $timeline->push(...$groups->get('', []));
        if ($this->conversation->isClosed() && $this->conversation->closed_at) {
            $closer = $this->conversation->closedBy?->name;
            $timeline->push(['key' => 'closed', 'label' => 'Conversación cerrada'.($closer ? ' por '.$closer : ''), 'at' => $this->conversation->closed_at]);
        }

        return $timeline;
    }

    public function editTitle(): void
    {
        $this->authorize('editTitle', $this->conversation);
        $this->resetValidation('titleDraft');
        $this->titleDraft = $this->conversation->title ?? '';
    }

    public function saveTitle(ConversationAssignmentService $assignments): void
    {
        $this->authorize('editTitle', $this->conversation);
        $this->validate(['titleDraft' => ['present', 'string', 'max:100']], [
            'titleDraft.max' => 'El título admite hasta 100 caracteres.',
        ]);
        $assignments->setTitle(auth()->user(), $this->conversation, $this->titleDraft);
        $this->conversation->refresh();
        $this->titleDraft = null;
        $this->dispatch('conversation-changed');
    }

    /** @return array<string, string> */
    public function getListeners(): array
    {
        return [
            'echo-private:conversations,NewIncomingMessage' => 'refreshConversation',
            'echo-private:conversations,ConversationClosed' => 'refreshConversation',
            'echo-private:conversations,ConversationTaken' => 'refreshConversation',
            'echo-private:conversations,ConversationUpdated' => 'refreshConversation',
        ];
    }

    /** @param array{conversation_id: int} $event */
    public function refreshConversation(array $event): void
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
