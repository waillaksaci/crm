<?php

namespace App\Services\MeetingNotes;

/**
 * What applying a set of suggestions actually did, phrased for the user.
 *
 * Mirrors BulkOutcome: a skip is reported rather than swallowed, so a partial
 * apply never reads as blanket success.
 */
readonly class ApplyOutcome
{
    /**
     * @param  array<int, string>  $applied  one label per suggestion written
     * @param  array<int, string>  $skipped  one whole sentence per skip
     */
    public function __construct(
        public array $applied = [],
        public array $skipped = [],
    ) {}

    public function message(): string
    {
        $count = count($this->applied);

        // The notes are logged on every apply, so say so even when nothing was
        // ticked: "no suggestions applied" on its own reads as a failure when
        // it was a deliberate choice.
        $sentence = $count > 0
            ? trans_choice('{1} Notes logged and :count suggestion applied.|[2,*] Notes logged and :count suggestions applied.', $count, ['count' => $count])
            : __('Notes logged. No suggestions were applied.');

        return trim($sentence.' '.implode(' ', $this->skipped));
    }

    /**
     * A skip is worth noticing, so it lands as a warning. Ticking nothing is
     * not a skip — the notes still got logged, which is what was asked.
     */
    public function level(): string
    {
        return $this->skipped === [] ? 'success' : 'error';
    }
}
