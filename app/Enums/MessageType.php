<?php

namespace App\Enums;

enum MessageType: string
{
    case Text = 'text';
    case Image = 'image';
    case Audio = 'audio';
    case Video = 'video';
    case Document = 'document';
    case Location = 'location';
    case Sticker = 'sticker';
    case Template = 'template';
    case System = 'system';
    case Unsupported = 'unsupported';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
