<?php

namespace App\Services\Dashboard;

use App\Enums\ConversationStatus;
use App\Enums\MessageStatus;
use App\Models\Attachment;
use App\Models\Contact;
use App\Models\Message;
use App\Services\Attachments\AttachmentDataDeletion;
use App\Services\WhatsApp\ContactPhoneLookup;
use App\Services\WhatsApp\WebhookDataDeletion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ContactDataDeletion
{
    public function __construct(
        private ContactPhoneLookup $phones,
        private WebhookDataDeletion $webhooks,
        private AttachmentDataDeletion $files,
    ) {}

    public function fingerprint(Contact $contact): string
    {
        return hash('sha256', json_encode($contact->only(['id', 'phone_number', 'whatsapp_id', 'display_name', 'profile_name']), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{rows: array<string, array{deleted: int, anonymized: int}>, files: array<string, int>, review: list<int>, failed: bool, time: string}
     */
    public function execute(int $contactId, string $fingerprint): array
    {
        $files = ['deleted' => 0, 'anonymized' => 0, 'missing' => 0, 'shared' => 0, 'failed' => 0];
        $failed = false;
        try {
            [$rows, $review] = DB::transaction(function () use ($contactId, $fingerprint, &$files): array {
                return $this->eraseContact($contactId, $fingerprint, $files);
            });
        } catch (ValidationException|AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Contact data deletion failed', ['exception_type' => $exception::class, 'code' => $exception->getCode()]);
            $failed = true;
            $rows = [];
            $review = [];
        }

        $time = now()->format('d/m/Y H:i:s T');

        return compact('rows', 'files', 'review', 'failed', 'time');
    }

    /**
     * @param  array<string, int>  $files
     * @return array{array<string, array{deleted: int, anonymized: int}>, list<int>}
     */
    private function eraseContact(int $contactId, string $fingerprint, array &$files): array
    {
        $contact = Contact::query()->lockForUpdate()->find($contactId);
        if (! $contact || ! hash_equals($fingerprint, $this->fingerprint($contact))) {
            throw ValidationException::withMessages(['phone' => 'El contacto ha cambiado. Vuelve a validar el teléfono.'])
                ->redirectTo(route('data-deletion.index'));
        }

        Gate::authorize('delete', $contact);
        $identities = array_unique([ContactPhoneLookup::normalize($contact->phone_number), ContactPhoneLookup::normalize($contact->whatsapp_id)]);
        foreach ($identities as $identity) {
            $this->phones->find($identity);
        }

        $conversationIds = $contact->conversations()->lockForUpdate()->pluck('id');
        $messages = Message::query()->where('contact_id', $contactId)->orWhereIntegerInRaw('conversation_id', $conversationIds)
            ->lockForUpdate()->get(['id', 'contact_id', 'conversation_id', 'whatsapp_message_id']);
        if ($messages->contains('contact_id', '!=', $contactId)
            || $messages->pluck('conversation_id')->diff($conversationIds)->isNotEmpty()) {
            throw ValidationException::withMessages(['phone' => 'Hay mensajes asociados a otro contacto. Revisa las conversaciones antes de continuar.'])
                ->redirectTo(route('data-deletion.index'));
        }

        $attachments = Attachment::query()->whereIntegerInRaw('message_id', $messages->modelKeys())
            ->lockForUpdate()->get(['id', 'disk', 'path']);

        $webhooks = $this->webhooks->erase($identities, $messages->pluck('whatsapp_message_id')->filter()->all());
        $rows = [
            'Webhooks de WhatsApp' => ['deleted' => $webhooks['deleted'], 'anonymized' => $webhooks['anonymized']],
            'Etiquetas del contacto' => ['deleted' => $contact->tags()->detach(), 'anonymized' => 0],
            'Etiquetas de conversaciones' => ['deleted' => DB::table('conversation_tag')->whereIntegerInRaw('conversation_id', $conversationIds)->delete(), 'anonymized' => 0],
            'Asignaciones' => ['deleted' => DB::table('conversation_assignments')->whereIntegerInRaw('conversation_id', $conversationIds)->delete(), 'anonymized' => 0],
            'Registros de adjuntos' => $this->deleteOrAnonymize(DB::table('attachments')->whereIntegerInRaw('id', $attachments->modelKeys()), [
                'path' => '', 'original_filename' => null, 'mime_type' => null, 'size' => null,
                'whatsapp_media_id' => null, 'sha256' => null,
            ]),
            'Mensajes' => $this->deleteOrAnonymize(DB::table('messages')->whereIntegerInRaw('id', $messages->modelKeys()), [
                'body' => null, 'whatsapp_message_id' => null, 'whatsapp_media_id' => null,
                'whatsapp_profile_name' => null, 'whatsapp_template_parameters' => null,
                'whatsapp_template_name' => null, 'whatsapp_template_language' => null,
                'error_code' => null, 'error_message' => null, 'status' => MessageStatus::Failed,
                'operator_id' => null, 'reopening_for_message_id' => null,
                'received_at' => null, 'sent_at' => null, 'delivered_at' => null, 'read_at' => null, 'failed_at' => null,
            ]),
            'Periodos de conversación' => ['deleted' => DB::table('conversation_periods')->whereIntegerInRaw('conversation_id', $conversationIds)->delete(), 'anonymized' => 0],
            'Conversaciones' => $this->deleteOrAnonymize(DB::table('conversations')->whereIntegerInRaw('id', $conversationIds), [
                'status' => ConversationStatus::Closed, 'assigned_operator_id' => null, 'closed_by' => null,
                'title' => null, 'source' => null, 'manual_language' => null, 'detected_language' => null, 'detected_language_source' => null,
                'started_at' => null, 'assigned_at' => null, 'first_response_at' => null, 'last_message_at' => null,
                'closed_at' => null, 'reopened_at' => null, 'busy_auto_reply_sent_at' => null, 'out_of_hours_auto_reply_sent_at' => null,
            ]),
            'Contactos' => $this->deleteOrAnonymize(DB::table('contacts')->where('id', $contactId), [
                'phone_number' => 'deleted-'.Str::uuid(), 'whatsapp_id' => 'deleted-'.Str::uuid(),
                'display_name' => null, 'profile_name' => null, 'language' => null,
                'first_seen_at' => null, 'last_seen_at' => null,
            ]),
        ];

        // Keep the database references available for a retry if storage fails.
        $this->files->erase($attachments, $files);

        return [$rows, $webhooks['review']];
    }

    /**
     * @param  array<string, mixed>  $anonymous
     * @return array{deleted: int, anonymized: int}
     */
    private function deleteOrAnonymize(Builder $query, array $anonymous): array
    {
        try {
            return ['deleted' => DB::transaction(fn (): int => $query->delete()), 'anonymized' => 0];
        } catch (QueryException $exception) {
            if (! in_array((string) $exception->getCode(), ['23000', '23503'], true)) {
                throw $exception;
            }

            $ids = $query->pluck('id');
            if ($ids->count() <= 1) {
                return ['deleted' => 0, 'anonymized' => $query->update($anonymous)];
            }

            // Only keep the rows actually protected by a foreign key.
            $deleted = $anonymized = 0;
            foreach ($ids->split(2) as $group) {
                $result = $this->deleteOrAnonymize((clone $query)->whereIntegerInRaw('id', $group), $anonymous);
                $deleted += $result['deleted'];
                $anonymized += $result['anonymized'];
            }

            return compact('deleted', 'anonymized');
        }
    }
}
