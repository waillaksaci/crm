<?php

namespace App\Services\MeetingNotes\Suggestions;

use App\Enums\DealStage;

readonly class StageChange
{
    public function __construct(
        public DealStage $from,
        public DealStage $to,
        public string $evidence,
    ) {}

    /**
     * Validate a stage change. Returns null if invalid.
     */
    public static function tryFrom(DealStage $from, string $to, string $evidence): ?self
    {
        $stage = DealStage::tryFrom($to);

        // Invalid stage value
        if ($stage === null) {
            return null;
        }

        // Can't move an already-closed deal
        if ($from->isClosed()) {
            return null;
        }

        // No-op suggestion
        if ($stage === $from) {
            return null;
        }

        return new self(from: $from, to: $stage, evidence: $evidence);
    }
}
