<?php

namespace App\Livewire\Conversations;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\ConversationStarterTemplate;
use App\Services\Conversations\ConversationReopeningService;
use App\Services\WhatsApp\WhatsAppMessageSender;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class MessageComposer extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public Conversation $conversation;

    public string $body = '';

    public ?int $templateId = null;

    public ?TemporaryUploadedFile $attachment = null;

    public function sendMessage(WhatsAppMessageSender $sender): void
    {
        $this->authorize('reply', $this->conversation);

        if (! $this->windowIsOpen()) {
            $field = $this->conversation->startedOutOfHours() ? 'reopen' : 'templateId';

            throw ValidationException::withMessages([
                $field => 'La ventana de WhatsApp ha terminado. Envía una plantilla.',
            ]);
        }

        $body = trim($this->body);
        $operatorId = auth()->user()->id;

        if ($this->attachment === null) {
            $this->validate(['body' => ['required', 'string', 'max:4096']]);
            $sender->queueOutboundMessage($this->conversation, $body, $operatorId);
        } else {
            $this->sendAttachment($sender, $this->attachment, $body, $operatorId);
        }

        $this->reset('body', 'attachment');
        $this->resetValidation(['body', 'attachment']);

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
            'attachmentMimeTypes' => implode(',', array_keys(WhatsAppMessageSender::ATTACHMENT_TYPES)),
            'attachmentLimit' => min(WhatsAppMessageSender::MAX_ATTACHMENT_KILOBYTES * 1024, UploadedFile::getMaxFilesize()),
            'showReopening' => $showReopening,
            'reopening' => $reopening,
            'templates' => $windowIsOpen || $showReopening
                ? collect()
                : ConversationStarterTemplate::orderBy('name')->orderBy('language')->get(),
        ]);
    }

    private function sendAttachment(
        WhatsAppMessageSender $sender,
        TemporaryUploadedFile $attachment,
        string $body,
        int $operatorId,
    ): void {
        if ($attachment->getSize() === 0) {
            throw ValidationException::withMessages([
                'attachment' => 'El archivo está vacío.',
            ]);
        }

        $mimeType = $attachment->getMimeType();
        $type = WhatsAppMessageSender::ATTACHMENT_TYPES[$mimeType] ?? null;

        if ($type === null) {
            throw ValidationException::withMessages([
                'attachment' => 'WhatsApp no admite este formato de archivo.',
            ]);
        }

        $maxKilobytes = $type === MessageType::Image ? 5 * 1024 : WhatsAppMessageSender::MAX_ATTACHMENT_KILOBYTES;
        $this->validate(
            ['attachment' => ['required', 'file', 'max:'.$maxKilobytes]],
            ['attachment.max' => 'El archivo supera el límite de tamaño para este formato.'],
        );

        if ($type === MessageType::Audio && $body !== '') {
            throw ValidationException::withMessages([
                'body' => 'Envía el texto en un mensaje separado. WhatsApp no admite texto junto al audio.',
            ]);
        }

        $this->validate(
            ['body' => ['string', 'max:1024']],
            ['body.max' => 'El texto que acompaña al archivo admite hasta 1024 caracteres.'],
        );

        $sender->queueOutboundAttachment($this->conversation, $attachment, $type, $body, $operatorId);
    }

    private function windowIsOpen(): bool
    {
        $this->conversation->loadMissing('latestIncomingMessage');

        return $this->conversation->serviceWindowEndsAt()?->isFuture() ?? false;
    }
}
