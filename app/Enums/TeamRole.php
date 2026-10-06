<?php

namespace App\Enums;

enum TeamRole: string
{
    case Owner = 'owner';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Member => 'Member',
        };
    }

    public function isOwner(): bool
    {
        return $this === self::Owner;
    }
}
