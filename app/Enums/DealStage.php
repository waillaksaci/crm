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
            self::Prospecting => 'bg-gray-100 text-gray-800',
            self::Qualification => 'bg-blue-100 text-blue-800',
            self::Proposal => 'bg-amber-100 text-amber-800',
            self::Negotiation => 'bg-purple-100 text-purple-800',
            self::Won => 'bg-green-100 text-green-800',
            self::Lost => 'bg-red-100 text-red-800',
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
