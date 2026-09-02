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
            self::Prospecting => 'bg-badge-slate/10 text-badge-slate',
            self::Qualification, self::Proposal, self::Negotiation => 'bg-badge-amber/10 text-badge-amber',
            self::Won => 'bg-badge-green/10 text-badge-green',
            self::Lost => 'bg-badge-red/10 text-badge-red',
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
