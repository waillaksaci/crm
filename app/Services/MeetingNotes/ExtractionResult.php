<?php

namespace App\Services\MeetingNotes;

use App\Services\MeetingNotes\Suggestions\BudgetChange;
use App\Services\MeetingNotes\Suggestions\NextStep;
use App\Services\MeetingNotes\Suggestions\StageChange;

readonly class ExtractionResult
{
    /**
     * @param  array<StageChange>  $stageChanges
     * @param  array<BudgetChange>  $budgetChanges
     * @param  array<NextStep>  $nextSteps
     */
    public function __construct(
        public array $stageChanges = [],
        public array $budgetChanges = [],
        public array $nextSteps = [],
    ) {}

    /**
     * Check if there are any suggestions at all.
     */
    public function isEmpty(): bool
    {
        return empty($this->stageChanges)
            && empty($this->budgetChanges)
            && empty($this->nextSteps);
    }

    /**
     * Count total suggestions.
     */
    public function count(): int
    {
        return count($this->stageChanges)
            + count($this->budgetChanges)
            + count($this->nextSteps);
    }
}
