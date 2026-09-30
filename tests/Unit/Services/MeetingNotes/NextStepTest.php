<?php

namespace Tests\Unit\Services\MeetingNotes;

use App\Services\MeetingNotes\Suggestions\NextStep;
use PHPUnit\Framework\TestCase;

class NextStepTest extends TestCase
{
    public function test_valid_next_step_is_accepted(): void
    {
        $step = NextStep::tryFrom(
            'Call the client',
            '2026-10-07',
            'Mentioned follow-up'
        );

        $this->assertNotNull($step);
        $this->assertEquals('Call the client', $step->body);
        $this->assertNotNull($step->dueAt);
    }

    public function test_next_step_without_due_date_is_accepted(): void
    {
        $step = NextStep::tryFrom(
            'Call the client',
            null,
            'No date mentioned'
        );

        $this->assertNotNull($step);
        $this->assertNull($step->dueAt);
    }

    public function test_empty_body_is_rejected(): void
    {
        $step = NextStep::tryFrom('', '2026-10-07', 'Empty');

        $this->assertNull($step);
    }

    public function test_whitespace_only_body_is_rejected(): void
    {
        $step = NextStep::tryFrom('   ', '2026-10-07', 'Spaces');

        $this->assertNull($step);
    }

    public function test_invalid_date_is_dropped_but_step_kept(): void
    {
        $step = NextStep::tryFrom(
            'Call the client',
            'not a date',
            'Bad date'
        );

        $this->assertNotNull($step);
        $this->assertNull($step->dueAt);
        $this->assertEquals('Call the client', $step->body);
    }

    public function test_valid_date_formats_are_parsed(): void
    {
        $step1 = NextStep::tryFrom('Step', '2026-10-07 14:30:00', 'ISO format');
        $step2 = NextStep::tryFrom('Step', 'tomorrow', 'Relative format');

        $this->assertNotNull($step1);
        $this->assertNotNull($step1->dueAt);
        $this->assertNotNull($step2);
        $this->assertNotNull($step2->dueAt);
    }
}
