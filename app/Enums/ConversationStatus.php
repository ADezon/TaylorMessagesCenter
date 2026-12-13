<?php

namespace App\Enums;

enum ConversationStatus: string
{
    case Pending = 'pending';
    case Assigned = 'assigned';
    case Active = 'active';
    case WaitingUser = 'waiting_user';
    case WaitingAgent = 'waiting_agent';
    case OutOfHours = 'out_of_hours';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Assigned => 'Assigned',
            self::Active => 'Active',
            self::WaitingUser => 'Waiting User',
            self::WaitingAgent => 'Waiting Agent',
            self::OutOfHours => 'Out of Hours',
            self::Closed => 'Closed',
        };
    }
}
