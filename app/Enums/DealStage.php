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
            self::Prospecting => 'bg-badge-slate-tint text-badge-slate-text dark:bg-badge-dark-slate-tint dark:text-badge-dark-slate-text',
            self::Qualification, self::Proposal, self::Negotiation => 'bg-badge-amber-tint text-badge-amber-text dark:bg-badge-dark-amber-tint dark:text-badge-dark-amber-text',
            self::Won => 'bg-badge-green-tint text-badge-green-text dark:bg-badge-dark-green-tint dark:text-badge-dark-green-text',
            self::Lost => 'bg-badge-red-tint text-badge-red-text dark:bg-badge-dark-red-tint dark:text-badge-dark-red-text',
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
