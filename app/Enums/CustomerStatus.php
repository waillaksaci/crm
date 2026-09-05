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
            self::Active => 'bg-badge-green-tint text-badge-green-text dark:bg-badge-dark-green-tint dark:text-badge-dark-green-text',
            self::Inactive => 'bg-badge-slate-tint text-badge-slate-text dark:bg-badge-dark-slate-tint dark:text-badge-dark-slate-text',
        };
    }
}
