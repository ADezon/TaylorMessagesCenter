<?php

namespace App\Enums;

enum ConversationLanguage: string
{
    case English = 'en';
    case Spanish = 'es';
    case Portuguese = 'pt';
    case French = 'fr';
    case Dutch = 'nl';
    case Swedish = 'sv';
    case German = 'de';

    public function label(): string
    {
        return match ($this) {
            self::English => 'Inglés',
            self::Spanish => 'Español',
            self::Portuguese => 'Portugués',
            self::French => 'Francés',
            self::Dutch => 'Neerlandés',
            self::Swedish => 'Svenska',
            self::German => 'Deutsch',
        };
    }
}
