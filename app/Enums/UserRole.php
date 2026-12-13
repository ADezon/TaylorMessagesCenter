<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Supervisor = 'supervisor';
    case Operator = 'operator';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Check if this role is at least as privileged as another role.
     */
    public function isAtLeast(UserRole $role): bool
    {
        return $this->level() >= $role->level();
    }

    public function level(): int
    {
        return match ($this) {
            self::Admin => 3,
            self::Supervisor => 2,
            self::Operator => 1,
        };
    }
}
