<?php

namespace App\Enums;

enum ConversationLanguageSource: string
{
    case Text = 'text';
    case PhonePrefix = 'prefix';
}
