<?php

namespace App\Enums;

enum OperatorStatus: string
{
    case Online = 'online';
    case Available = 'available';
    case Busy = 'busy';
    case Away = 'away';
    case Offline = 'offline';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
