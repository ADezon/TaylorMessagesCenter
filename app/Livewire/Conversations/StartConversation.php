<?php

namespace App\Livewire\Conversations;

use App\Models\Contact;
use App\Models\ConversationStarterTemplate;
use App\Services\Conversations\ConversationService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Iniciar chat')]
class StartConversation extends Component
{
    use AuthorizesRequests;

    public Contact $contact;

    public ?int $templateId = null;

    public function mount(Contact $contact): void
    {
        $this->authorize('view', $contact);
        $this->contact = $contact;

        $conversation = $contact->openConversations()->first();

        if ($conversation !== null && auth()->user()->can('view', $conversation)) {
            $this->redirectRoute('conversations.show', $conversation, navigate: true);
        }
    }

    public function sendTemplate(ConversationService $conversations): void
    {
        $this->authorize('view', $this->contact);

        $conversation = $conversations->startOutboundConversation(
            $this->contact,
            auth()->user(),
            $this->templateId,
        );

        if (auth()->user()->cannot('view', $conversation)) {
            return;
        }

        $this->resetValidation('templateId');
        $this->redirectRoute('conversations.show', $conversation, navigate: true);
    }

    public function render(): View
    {
        $this->authorize('view', $this->contact);

        $conversation = $this->contact->conversations()->first();
        $chatUnavailable = $conversation && auth()->user()->cannot('reopenClosed', $conversation);

        return view('livewire.conversations.start-conversation', [
            'chatUnavailable' => $chatUnavailable,
            'templates' => $chatUnavailable ? collect() : ConversationStarterTemplate::orderBy('name')->orderBy('language')->get(),
        ]);
    }
}
