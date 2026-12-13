<?php

namespace App\Enums;

enum MessageStatus: string
{
    case Received = 'received';
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
