<?php

namespace App\Services\WhatsApp;

class WhatsAppWebhookParser
{
    /**
     * Parse the raw webhook payload into a structured array of messages and statuses.
     *
     * @return array{
     *     messages: array<int, array{from: string, id: string, type: string, body: string|null, timestamp: string|null, profile_name: string|null, media_id: string|null}>,
     *     statuses: array<int, array{id: string, status: string, timestamp: string|null, recipient_id: string|null}>,
     * }
     */
    public function parse(array $payload): array
    {
        $messages = [];
        $statuses = [];

        $entries = $payload['entry'] ?? [];

        foreach ($entries as $entry) {
            $changes = $entry['changes'] ?? [];

            foreach ($changes as $change) {
                $value = $change['value'] ?? [];

                $rawMessages = $value['messages'] ?? [];
                $rawStatuses = $value['statuses'] ?? [];
                $contacts = $value['contacts'] ?? [];

                foreach ($rawMessages as $msg) {
                    $contact = $this->findContact($contacts, $msg['from'] ?? '');
                    $type = $msg['type'] ?? 'text';
                    $media = in_array($type, ['image', 'audio', 'video', 'document', 'sticker'], true)
                        ? ($msg[$type] ?? [])
                        : [];
                    $mediaId = $media['id'] ?? null;

                    $messages[] = [
                        'from' => $msg['from'] ?? '',
                        'id' => $msg['id'] ?? '',
                        'type' => $type,
                        'body' => $msg['text']['body'] ?? $msg['body'] ?? $media['caption'] ?? null,
                        'media_id' => is_string($mediaId) && $mediaId !== '' ? $mediaId : null,
                        'timestamp' => $msg['timestamp'] ?? null,
                        'profile_name' => $contact['profile']['name'] ?? null,
                    ];
                }

                foreach ($rawStatuses as $status) {
                    $statuses[] = [
                        'id' => $status['id'] ?? '',
                        'status' => $status['status'] ?? '',
                        'timestamp' => $status['timestamp'] ?? null,
                        'recipient_id' => $status['recipient_id'] ?? null,
                    ];
                }
            }
        }

        return compact('messages', 'statuses');
    }

    /**
     * @param  array<int, array{wa_id: string, profile: array{name: string}}>  $contacts
     */
    private function findContact(array $contacts, string $waId): ?array
    {
        foreach ($contacts as $contact) {
            if (($contact['wa_id'] ?? '') === $waId) {
                return $contact;
            }
        }

        return null;
    }
}
