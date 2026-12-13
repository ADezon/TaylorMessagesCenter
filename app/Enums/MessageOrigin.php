<?php

namespace App\Enums;

enum MessageOrigin: string
{
    case Customer = 'customer';
    case Operator = 'operator';
    case System = 'system';
}
