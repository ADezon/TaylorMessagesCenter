<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppWebhookEvent;
use RuntimeException;
use stdClass;

class WebhookDataDeletion
{
    /**
     * @param  array<int, string>  $identities
     * @param  array<int, string>  $messageIds
     * @return array{deleted: int, anonymized: int, review: list<int>}
     */
    public function erase(array $identities, array $messageIds): array
    {
        $deleted = $anonymized = 0;
        $review = [];
        $ids = array_fill_keys($messageIds, true);
        $events = WhatsAppWebhookEvent::query()->select(['id', 'payload_json', 'error_message'])->lazyById(200);

        foreach ($events as $event) {
            $payload = json_decode($event->payload_json, flags: JSON_BIGINT_AS_STRING);
            $changed = $otherData = false;

            foreach ((array) ($payload->entry ?? []) as $entry) {
                foreach ((array) ($entry->changes ?? []) as $change) {
                    $value = $change->value ?? null;
                    if (! $value instanceof stdClass) {
                        $otherData = true;

                        continue;
                    }

                    foreach (['contacts' => 'wa_id', 'messages' => 'from', 'statuses' => 'recipient_id'] as $key => $field) {
                        if (! is_array($value->{$key} ?? null)) {
                            continue;
                        }

                        foreach ($value->{$key} as $index => $item) {
                            $identifier = $item->{$field} ?? '';
                            $id = $item->id ?? null;
                            if ($this->matches($identifier, $identities) || ($key !== 'contacts' && is_string($id) && isset($ids[$id]))) {
                                unset($value->{$key}[$index]);
                                $changed = true;
                            } elseif ($key === 'messages' && ($this->matches($item->context->from ?? '', $identities)
                                || (is_string($item->context->id ?? null) && isset($ids[$item->context->id])))) {
                                unset($item->context);
                                $changed = true;
                            }
                        }

                        $value->{$key} = array_values($value->{$key});
                    }

                    $remaining = array_diff_key((array) $value, array_flip(['messaging_product', 'metadata']));
                    if (array_filter($remaining) !== []) {
                        $otherData = true;
                    }
                }
            }

            $errorMatches = $this->mentions($event->error_message ?? '', $identities);
            if (! $changed && ! $errorMatches) {
                if ($this->mentions($event->payload_json, $identities)) {
                    $review[] = $event->id;
                }

                continue;
            }

            $query = WhatsAppWebhookEvent::query()->whereKey($event->id)->where('payload_json', $event->payload_json);
            if ($changed && ! $otherData) {
                $affected = $query->delete();
                $deleted += $affected;
            } else {
                $json = $changed ? json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $event->payload_json;
                $affected = $query->update(['payload_json' => $json, 'error_message' => null]);
                $anonymized += $affected;
                if ($this->mentions($json, $identities)) {
                    $review[] = $event->id;
                }
            }

            if ($affected !== 1) {
                throw new RuntimeException('Webhook changed during deletion.');
            }
        }

        return compact('deleted', 'anonymized', 'review');
    }

    /** @param  array<int, string>  $identities */
    private function matches(mixed $identifier, array $identities): bool
    {
        if (! is_string($identifier) && ! is_int($identifier)) {
            return false;
        }

        $number = ContactPhoneLookup::normalize((string) $identifier);

        return $number !== '' && in_array($number, $identities, true);
    }

    /** @param  array<int, string>  $identities */
    private function mentions(string $text, array $identities): bool
    {
        foreach ($identities as $identity) {
            if ($identity !== '' && preg_match('/(?<!\d)'.preg_quote($identity, '/').'(?!\d)/', $text)) {
                return true;
            }
        }

        return false;
    }
}
