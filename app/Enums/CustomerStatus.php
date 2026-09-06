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
            self::Active => 'bg-badge-success-tint text-badge-success-text dark:bg-badge-dark-success-tint dark:text-badge-dark-success-text',
            self::Inactive => 'bg-badge-neutral-tint text-badge-neutral-text dark:bg-badge-dark-neutral-tint dark:text-badge-dark-neutral-text',
        };
    }
}
