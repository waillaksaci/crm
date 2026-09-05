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
            self::New => 'bg-badge-slate-tint text-badge-slate-text dark:bg-badge-dark-slate-tint dark:text-badge-dark-slate-text',
            self::Contacted, self::Qualified => 'bg-badge-amber-tint text-badge-amber-text dark:bg-badge-dark-amber-tint dark:text-badge-dark-amber-text',
            self::Unqualified => 'bg-badge-red-tint text-badge-red-text dark:bg-badge-dark-red-tint dark:text-badge-dark-red-text',
            self::Converted => 'bg-badge-green-tint text-badge-green-text dark:bg-badge-dark-green-tint dark:text-badge-dark-green-text',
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
