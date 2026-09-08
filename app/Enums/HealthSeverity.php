<?php

namespace App\Enums;

enum HealthSeverity: string
{
    case Critical = 'critical';
    case Warning = 'warning';
    case Minor = 'minor';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Critical',
            self::Warning => 'Warning',
            self::Minor => 'Minor',
        };
    }

    /**
     * How heavily an issue of this severity pulls the score down. Used as the
     * weight in CrmHealthService::report().
     */
    public function weight(): int
    {
        return match ($this) {
            self::Critical => 3,
            self::Warning => 2,
            self::Minor => 1,
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Critical => 'bg-badge-error-tint text-badge-error-text dark:bg-badge-dark-error-tint dark:text-badge-dark-error-text',
            self::Warning => 'bg-badge-warning-tint text-badge-warning-text dark:bg-badge-dark-warning-tint dark:text-badge-dark-warning-text',
            self::Minor => 'bg-badge-neutral-tint text-badge-neutral-text dark:bg-badge-dark-neutral-tint dark:text-badge-dark-neutral-text',
        };
    }
}
