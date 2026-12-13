<?php

namespace App\Services\WhatsApp;

use App\Enums\ConversationLanguage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ConversationLanguageDetector
{
    public function detect(?string $text): ?ConversationLanguage
    {
        $url = config('services.language_detector.url');

        if (! is_string($url) || $url === '' || $text === null || trim($text) === '') {
            return null;
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(0.25)
                ->timeout(0.75)
                ->post(rtrim($url, '/').'/detect', [
                    'text' => mb_substr($text, 0, 2000),
                    'languages' => array_column(ConversationLanguage::cases(), 'value'),
                ]);
        } catch (ConnectionException) {
            Log::warning('WhatsApp language detector could not be reached.');

            return null;
        }

        if (! $response->ok()) {
            Log::warning('WhatsApp language detector returned an unexpected status.', ['status' => $response->status()]);

            return null;
        }

        $language = $response->json('language');

        return is_string($language) ? ConversationLanguage::tryFrom($language) : null;
    }

    public function fromPhonePrefix(string $phoneNumber): ?ConversationLanguage
    {
        $phoneNumber = ltrim(trim($phoneNumber), '+');

        if (! ctype_digit($phoneNumber)) {
            return null;
        }

        if (str_starts_with($phoneNumber, '351')) {
            return ConversationLanguage::Portuguese;
        }

        return match (substr($phoneNumber, 0, 2)) {
            '31' => ConversationLanguage::Dutch,
            '33' => ConversationLanguage::French,
            '34' => ConversationLanguage::Spanish,
            '44' => ConversationLanguage::English,
            '46' => ConversationLanguage::Swedish,
            '49' => ConversationLanguage::German,
            default => null,
        };
    }
}
