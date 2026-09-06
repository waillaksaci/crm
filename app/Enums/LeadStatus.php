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
            self::New => 'bg-badge-neutral-tint text-badge-neutral-text dark:bg-badge-dark-neutral-tint dark:text-badge-dark-neutral-text',
            self::Contacted, self::Qualified => 'bg-badge-warning-tint text-badge-warning-text dark:bg-badge-dark-warning-tint dark:text-badge-dark-warning-text',
            self::Unqualified => 'bg-badge-error-tint text-badge-error-text dark:bg-badge-dark-error-tint dark:text-badge-dark-error-text',
            self::Converted => 'bg-badge-success-tint text-badge-success-text dark:bg-badge-dark-success-tint dark:text-badge-dark-success-text',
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
