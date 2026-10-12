<?php

namespace App\Enums;

enum DealStage: string
{
    case Prospecting = 'prospecting';
    case Qualification = 'qualification';
    case Proposal = 'proposal';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Prospecting => 'Prospecting',
            self::Qualification => 'Qualification',
            self::Proposal => 'Proposal',
            self::Negotiation => 'Negotiation',
            self::Won => 'Won',
            self::Lost => 'Lost',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Prospecting => 'bg-badge-neutral-tint text-badge-neutral-text dark:bg-badge-dark-neutral-tint dark:text-badge-dark-neutral-text',
            self::Qualification, self::Proposal, self::Negotiation => 'bg-badge-warning-tint text-badge-warning-text dark:bg-badge-dark-warning-tint dark:text-badge-dark-warning-text',
            self::Won => 'bg-badge-success-tint text-badge-success-text dark:bg-badge-dark-success-tint dark:text-badge-dark-success-text',
            self::Lost => 'bg-badge-error-tint text-badge-error-text dark:bg-badge-dark-error-tint dark:text-badge-dark-error-text',
        };
    }

    /**
     * The solid fill for this stage wherever it is drawn as a bar: the
     * dashboard breakdown and the stage track on a deal. The two endings
     * take their own colours; every open stage is the primary.
     */
    public function fillClasses(): string
    {
        return match ($this) {
            self::Won => 'bg-success dark:bg-success-dark',
            self::Lost => 'bg-muted dark:bg-muted-dark',
            default => 'bg-primary dark:bg-primary-dark',
        };
    }

    /**
     * Whether a deal in this stage is out of the active pipeline.
     */
    public function isClosed(): bool
    {
        return match ($this) {
            self::Won, self::Lost => true,
            default => false,
        };
    }
}
