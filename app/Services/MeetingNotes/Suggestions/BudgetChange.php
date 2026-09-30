<?php

namespace App\Services\MeetingNotes\Suggestions;

readonly class BudgetChange
{
    public function __construct(
        public float $amount,
        public string $evidence,
    ) {}

    /**
     * Validate a budget change. Returns null if invalid.
     */
    public static function tryFrom(mixed $amount, string $evidence): ?self
    {
        // Must be numeric
        if (! is_numeric($amount)) {
            return null;
        }

        $amount = (float) $amount;

        // Must be positive
        if ($amount <= 0) {
            return null;
        }

        return new self(amount: $amount, evidence: $evidence);
    }
}
