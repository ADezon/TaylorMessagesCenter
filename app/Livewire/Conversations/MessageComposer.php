<?php

namespace App\Livewire\Conversations;

use App\Models\Conversation;
use App\Models\ConversationStarterTemplate;
use App\Services\Conversations\ConversationReopeningService;
use App\Services\WhatsApp\WhatsAppMessageSender;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class MessageComposer extends Component
{
    use AuthorizesRequests;

    public Conversation $conversation;

    public string $body = '';

    public ?int $templateId = null;

    public function sendMessage(): void
    {
        $this->authorize('reply', $this->conversation);

        if (! $this->windowIsOpen()) {
            $field = $this->conversation->startedOutOfHours() ? 'reopen' : 'templateId';

            throw ValidationException::withMessages([
                $field => 'La ventana de WhatsApp ha terminado. Envía una plantilla.',
            ]);
        }

        $this->validate([
            'body' => ['required', 'string', 'max:4096'],
        ]);

        app(WhatsAppMessageSender::class)->queueOutboundMessage(
            $this->conversation,
            trim($this->body),
            auth()->user()->id,
        );

        $this->body = '';

        $this->dispatch('message-sent');
    }

    public function sendTemplate(WhatsAppMessageSender $sender): void
    {
        $this->authorize('reply', $this->conversation);

        if ($this->windowIsOpen()) {
            throw ValidationException::withMessages([
                'body' => 'El contacto ya ha respondido. Puedes escribirle directamente.',
            ]);
        }

        if ($this->conversation->startedOutOfHours()) {
            throw ValidationException::withMessages([
                'reopen' => 'Usa el botón Reabrir conversación para enviar la plantilla de este chat.',
            ]);
        }

        $template = ConversationStarterTemplate::forSending($this->templateId);
        $sender->queueOutboundTemplate($this->conversation, $template->name, $template->language, auth()->user()->id);
        $this->reset('templateId');
        $this->resetValidation('templateId');

        $this->dispatch('message-sent');
    }

    public function reopenConversation(ConversationReopeningService $reopening): void
    {
        $reopening->send($this->conversation, auth()->user());

        $this->resetValidation('reopen');
        $this->dispatch('message-sent');
    }

    public function render(): View
    {
        $windowIsOpen = $this->windowIsOpen();
        $showReopening = ! $windowIsOpen && $this->conversation->startedOutOfHours();
        $reopening = $showReopening && auth()->user()->can('reopen', $this->conversation)
            ? app(ConversationReopeningService::class)->state($this->conversation)
            : null;

        return view('livewire.conversations.message-composer', [
            'windowIsOpen' => $windowIsOpen,
            'showReopening' => $showReopening,
            'reopening' => $reopening,
            'templates' => $windowIsOpen || $showReopening
                ? collect()
                : ConversationStarterTemplate::orderBy('name')->orderBy('language')->get(),
        ]);
    }

    private function windowIsOpen(): bool
    {
        $this->conversation->loadMissing('latestIncomingMessage');

        return $this->conversation->serviceWindowEndsAt()?->isFuture() ?? false;
    }
}
