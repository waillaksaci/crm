<?php

namespace App\Enums;

enum LeadStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Qualified = 'qualified';
    case Unqualified = 'unqualified';
    case Converted = 'converted';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Contacted => 'Contacted',
            self::Qualified => 'Qualified',
            self::Unqualified => 'Unqualified',
            self::Converted => 'Converted',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::New => 'bg-badge-slate/10 text-badge-slate',
            self::Contacted, self::Qualified => 'bg-badge-amber/10 text-badge-amber',
            self::Unqualified => 'bg-badge-red/10 text-badge-red',
            self::Converted => 'bg-badge-green/10 text-badge-green',
        };
    }

    /**
     * The statuses assignable through the create/edit form. Excludes
     * Converted, which is only ever set by the lead-conversion process.
     *
     * @return array<int, self>
     */
    public static function selectable(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $case) => $case !== self::Converted,
        ));
    }
}
