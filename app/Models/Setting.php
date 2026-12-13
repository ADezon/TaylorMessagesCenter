<?php

namespace App\Models;

use App\Enums\ConversationLanguage;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public const string DEFAULT_TIMEZONE = 'Europe/Madrid';

    public const int DEFAULT_AUTO_CLOSE_HOURS = 48;

    protected $fillable = [
        'key',
        'value',
        'type',
    ];

    public static function businessTimezone(): string
    {
        $timezone = self::query()->where('key', 'default_timezone')->value('value');

        return is_string($timezone) && in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)
            ? $timezone
            : self::DEFAULT_TIMEZONE;
    }

    public static function reopeningTemplateKey(ConversationLanguage $language): string
    {
        return 'whatsapp_reopening_templates.'.$language->value;
    }

    /** @return array{personalizedName: string, neutralName: string, metaLanguage: string}|null */
    public static function reopeningTemplates(ConversationLanguage $language): ?array
    {
        $value = self::query()->where('key', self::reopeningTemplateKey($language))->value('value');

        return self::decodeReopeningTemplates($value);
    }

    /** @return array<string, array{personalizedName: string, neutralName: string, metaLanguage: string}|null> */
    public static function reopeningTemplatesByLanguage(): array
    {
        $languagesByKey = [];
        foreach (ConversationLanguage::cases() as $language) {
            $languagesByKey[self::reopeningTemplateKey($language)] = $language->value;
        }

        return self::query()->whereIn('key', array_keys($languagesByKey))
            ->orderBy('key')
            ->pluck('value', 'key')
            ->mapWithKeys(fn (?string $value, string $key): array => [$languagesByKey[$key] => self::decodeReopeningTemplates($value)])
            ->all();
    }

    /** @return array{personalizedName: string, neutralName: string, metaLanguage: string}|null */
    private static function decodeReopeningTemplates(?string $value): ?array
    {
        $templates = $value === null ? null : json_decode($value, true);

        if (! is_string($templates['personalizedName'] ?? null)
            || ! is_string($templates['neutralName'] ?? null)
            || ! is_string($templates['metaLanguage'] ?? null)) {
            return null;
        }

        return [
            'personalizedName' => $templates['personalizedName'],
            'neutralName' => $templates['neutralName'],
            'metaLanguage' => $templates['metaLanguage'],
        ];
    }

    public static function conversationAutoCloseHours(): int
    {
        $hours = filter_var(
            self::query()->where('key', 'conversation_auto_close_hours')->value('value'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        return $hours === false ? self::DEFAULT_AUTO_CLOSE_HOURS : $hours;
    }
}
