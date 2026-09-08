<?php

namespace App\Support;

/**
 * What a bulk action actually did, phrased for the user.
 *
 * Records the caller's own records that were skipped by policy so they can be
 * reported rather than silently dropped. Ids that matched nothing are not
 * counted: scoping means those belong to somebody else, and they are none of
 * this user's business.
 */
class BulkOutcome
{
    public function __construct(
        public readonly int $affected,
        public readonly int $skipped,
        public readonly string $noun,
        public readonly string $pluralNoun,
        public readonly string $skipReason,
        public readonly string $verb = 'Updated',
    ) {}

    public function message(): string
    {
        $noun = fn (int $n) => $n === 1 ? $this->noun : $this->pluralNoun;

        $sentence = $this->affected > 0
            ? "{$this->verb} {$this->affected} {$noun($this->affected)}."
            : 'No '.$this->pluralNoun.' were '.strtolower($this->verb).'.';

        if ($this->skipped > 0) {
            $was = $this->skipped === 1 ? 'was' : 'were';
            $sentence .= " {$this->skipped} {$was} skipped because {$this->skipReason}.";
        }

        return $sentence;
    }

    /**
     * Skips are worth noticing, so they land as a warning rather than a
     * success even when some records did go through.
     */
    public function level(): string
    {
        return $this->skipped > 0 || $this->affected === 0 ? 'error' : 'success';
    }
}
