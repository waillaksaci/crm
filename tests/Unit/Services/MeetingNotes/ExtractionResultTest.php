<?php

namespace Tests\Unit\Services\MeetingNotes;

use App\Enums\DealStage;
use App\Services\MeetingNotes\ExtractionResult;
use App\Services\MeetingNotes\Suggestions\BudgetChange;
use App\Services\MeetingNotes\Suggestions\NextStep;
use App\Services\MeetingNotes\Suggestions\StageChange;
use PHPUnit\Framework\TestCase;

class ExtractionResultTest extends TestCase
{
    public function test_empty_result_is_recognized(): void
    {
        $result = new ExtractionResult;

        $this->assertTrue($result->isEmpty());
        $this->assertEquals(0, $result->count());
    }

    public function test_result_with_suggestions_is_not_empty(): void
    {
        $stageChange = StageChange::tryFrom(
            DealStage::Prospecting,
            'qualification',
            'Evidence'
        );

        $result = new ExtractionResult(
            stageChanges: [$stageChange]
        );

        $this->assertFalse($result->isEmpty());
        $this->assertEquals(1, $result->count());
    }

    public function test_count_includes_all_suggestion_types(): void
    {
        $stage = StageChange::tryFrom(
            DealStage::Prospecting,
            'qualification',
            'E1'
        );
        $budget = BudgetChange::tryFrom(5000, 'E2');
        $step = NextStep::tryFrom('Follow up', '2026-10-07', 'E3');

        $result = new ExtractionResult(
            stageChanges: [$stage],
            budgetChanges: [$budget],
            nextSteps: [$step]
        );

        $this->assertEquals(3, $result->count());
    }
}
