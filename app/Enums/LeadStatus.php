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
            self::New => 'bg-blue-100 text-blue-800',
            self::Contacted => 'bg-yellow-100 text-yellow-800',
            self::Qualified => 'bg-purple-100 text-purple-800',
            self::Unqualified => 'bg-gray-100 text-gray-800',
            self::Converted => 'bg-green-100 text-green-800',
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
