<?php

namespace App\Services\Conversations;

use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppMessageSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ConversationReopeningService
{
    public function __construct(private WhatsAppMessageSender $sender) {}

    /**
     * @return array{
     *     incoming: Message|null,
     *     templates: array{personalizedName: string, neutralName: string, metaLanguage: string}|null,
     *     failed: bool,
     *     blockedReason: string|null,
     * }
     */
    public function state(Conversation $conversation): array
    {
        $incoming = $conversation->latestIncomingMessage;
        $status = $incoming === null ? null : $conversation->messages()
            ->where('reopening_for_message_id', $incoming->id)
            ->reorder('id', 'desc')
            ->first(['status'])?->status;

        $language = $conversation->manual_language;
        $templates = $language === null ? null : Setting::reopeningTemplates($language);

        return [
            'incoming' => $incoming,
            'templates' => $templates,
            'failed' => $status === MessageStatus::Failed,
            'blockedReason' => match (true) {
                $incoming === null => 'El chat todavía no tiene un mensaje entrante.',
                $conversation->serviceWindowEndsAt()?->isFuture() === true => 'La ventana de WhatsApp está abierta. Puedes escribir al contacto.',
                $status === MessageStatus::Queued, $status === MessageStatus::Sending => 'Enviando la plantilla de reapertura.',
                $status !== null && $status !== MessageStatus::Failed => 'Plantilla enviada. Esperando la respuesta del contacto.',
                $language === null => 'Marca el idioma del chat para reabrir la conversación.',
                $templates === null => 'Falta configurar las plantillas de reinicio para este idioma.',
                default => null,
            },
        ];
    }

    public function send(Conversation $conversation, User $operator): Message
    {
        return DB::transaction(function () use ($conversation, $operator): Message {
            $conversation = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            Gate::forUser($operator)->authorize('reopen', $conversation);

            $state = $this->state($conversation);
            $incoming = $state['incoming'];
            $templates = $state['templates'];

            if ($state['blockedReason'] !== null || $incoming === null || $templates === null) {
                throw ValidationException::withMessages([
                    'reopen' => $state['blockedReason'] ?? 'La plantilla de reapertura no está disponible.',
                ]);
            }

            $profileName = $incoming->whatsapp_profile_name;

            return $this->sender->queueOutboundTemplate(
                $conversation,
                $profileName === null ? $templates['neutralName'] : $templates['personalizedName'],
                $templates['metaLanguage'],
                $operator->id,
                $profileName === null ? [] : ['name' => $profileName],
                $incoming->id,
            );
        }, attempts: 3);
    }
}
