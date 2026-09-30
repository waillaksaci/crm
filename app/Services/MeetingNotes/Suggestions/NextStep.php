<?php

namespace App\Services\MeetingNotes\Suggestions;

use Carbon\Carbon;

readonly class NextStep
{
    public function __construct(
        public string $body,
        public ?Carbon $dueAt,
        public string $evidence,
    ) {}

    /**
     * Validate a next step. Returns null if body is empty.
     */
    public static function tryFrom(string $body, ?string $dueAt, string $evidence): ?self
    {
        $body = trim($body);

        // Body is required
        if (empty($body)) {
            return null;
        }

        $parsedDueAt = null;
        if ($dueAt !== null) {
            try {
                $parsedDueAt = Carbon::parse($dueAt);
            } catch (\Exception) {
                // If the date doesn't parse, drop it but keep the next step
            }
        }

        return new self(body: $body, dueAt: $parsedDueAt, evidence: $evidence);
    }
}
