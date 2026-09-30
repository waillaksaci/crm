<?php

namespace Tests\Unit\Services\MeetingNotes;

use App\Services\MeetingNotes\Suggestions\BudgetChange;
use PHPUnit\Framework\TestCase;

class BudgetChangeTest extends TestCase
{
    public function test_valid_budget_amount_is_accepted(): void
    {
        $change = BudgetChange::tryFrom(5000, 'Quoted $5000');

        $this->assertNotNull($change);
        $this->assertEquals(5000, $change->amount);
    }

    public function test_numeric_string_is_cast(): void
    {
        $change = BudgetChange::tryFrom('2500.50', 'Budget $2500.50');

        $this->assertNotNull($change);
        $this->assertEquals(2500.50, $change->amount);
    }

    public function test_zero_is_rejected(): void
    {
        $change = BudgetChange::tryFrom(0, 'Zero');

        $this->assertNull($change);
    }

    public function test_negative_amount_is_rejected(): void
    {
        $change = BudgetChange::tryFrom(-1000, 'Negative');

        $this->assertNull($change);
    }

    public function test_non_numeric_value_is_rejected(): void
    {
        $change = BudgetChange::tryFrom('not a number', 'Invalid');

        $this->assertNull($change);
    }
}
