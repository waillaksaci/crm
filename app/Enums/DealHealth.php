<?php

namespace App\Enums;

enum DealHealth: string
{
    case Healthy = 'healthy';
    case AtRisk = 'at_risk';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Healthy => 'Healthy',
            self::AtRisk => 'At risk',
            self::Critical => 'Critical',
        };
    }

    /**
     * Health is a verdict, so it uses the status hues rather than decoration.
     */
    public function dotClasses(): string
    {
        return match ($this) {
            self::Healthy => 'bg-success dark:bg-success-dark',
            self::AtRisk => 'bg-warning dark:bg-warning-dark',
            self::Critical => 'bg-error dark:bg-error-dark',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Healthy => 'bg-badge-success-tint text-badge-success-text dark:bg-badge-dark-success-tint dark:text-badge-dark-success-text',
            self::AtRisk => 'bg-badge-warning-tint text-badge-warning-text dark:bg-badge-dark-warning-tint dark:text-badge-dark-warning-text',
            self::Critical => 'bg-badge-error-tint text-badge-error-text dark:bg-badge-dark-error-tint dark:text-badge-dark-error-text',
        };
    }
}
