<?php

namespace App\Enums;

enum CustomerStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Inactive => 'Inactive',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Active => 'bg-badge-green/10 text-badge-green',
            self::Inactive => 'bg-badge-slate/10 text-badge-slate',
        };
    }
}
