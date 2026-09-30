<?php

namespace Tests\Unit\Services\MeetingNotes;

use App\Enums\DealStage;
use App\Services\MeetingNotes\Suggestions\StageChange;
use PHPUnit\Framework\TestCase;

class StageChangeTest extends TestCase
{
    public function test_valid_stage_change_is_accepted(): void
    {
        $change = StageChange::tryFrom(
            DealStage::Prospecting,
            'qualification',
            'Customer is ready'
        );

        $this->assertNotNull($change);
        $this->assertEquals(DealStage::Prospecting, $change->from);
        $this->assertEquals(DealStage::Qualification, $change->to);
    }

    public function test_invalid_stage_value_is_rejected(): void
    {
        $change = StageChange::tryFrom(
            DealStage::Prospecting,
            'invalid_stage',
            'Typo'
        );

        $this->assertNull($change);
    }

    public function test_no_op_stage_change_is_rejected(): void
    {
        $change = StageChange::tryFrom(
            DealStage::Prospecting,
            'prospecting',
            'Same stage'
        );

        $this->assertNull($change);
    }

    public function test_cannot_change_won_deal(): void
    {
        $change = StageChange::tryFrom(
            DealStage::Won,
            'lost',
            'Change mind'
        );

        $this->assertNull($change);
    }

    public function test_cannot_change_lost_deal(): void
    {
        $change = StageChange::tryFrom(
            DealStage::Lost,
            'won',
            'Reopen'
        );

        $this->assertNull($change);
    }
}
