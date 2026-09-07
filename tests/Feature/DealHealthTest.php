<?php

namespace Tests\Feature;

use App\Enums\DealHealth;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DealHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->customer = Customer::factory()->for($this->user)->create();
    }

    /**
     * A deal with nothing wrong with it: worked recently, a next step booked,
     * no deadline pressure. Each test below perturbs exactly one of those.
     */
    private function healthyDeal(array $attributes = []): Deal
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create(array_merge([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
        ], $attributes));

        Activity::factory()->for($this->user)->for($deal, 'subject')->create([
            'created_at' => now()->subDays(2),
            'due_at' => now()->addDays(3),
            'completed_at' => null,
        ]);

        return $deal->fresh()->loadAggregatesForHealth();
    }

    public function test_a_well_tended_deal_is_healthy_with_no_reasons(): void
    {
        $deal = $this->healthyDeal();

        $this->assertSame(DealHealth::Healthy, $deal->healthScore());
        $this->assertSame([], $deal->reasons());
    }

    public function test_a_stale_deal_fires_only_the_activity_signal(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
        ]);
        // Old, but a next step is still booked, so only staleness should fire.
        Activity::factory()->for($this->user)->for($deal, 'subject')->create([
            'created_at' => now()->subDays(20),
            'due_at' => now()->addDays(3),
            'completed_at' => null,
        ]);

        $deal = $deal->fresh()->loadAggregatesForHealth();

        $this->assertSame(['No activity for 20 days'], $deal->reasons());
        $this->assertSame(DealHealth::AtRisk, $deal->healthScore());
    }

    public function test_a_deal_with_no_activity_at_all_is_measured_from_creation(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
            'created_at' => now()->subDays(30),
            'updated_at' => now()->subDays(1),
        ]);

        $reasons = $deal->fresh()->loadAggregatesForHealth()->reasons();

        $this->assertContains('Nothing logged since it was created 30 days ago', $reasons);
    }

    public function test_a_brand_new_deal_is_not_punished_for_having_no_history(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
        ]);

        $reasons = $deal->fresh()->loadAggregatesForHealth()->reasons();

        // Only the missing next step, not staleness.
        $this->assertSame(['No next step scheduled'], $reasons);
    }

    public function test_a_missing_next_step_fires_only_that_signal(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
        ]);
        Activity::factory()->for($this->user)->for($deal, 'subject')->create([
            'created_at' => now()->subDays(2),
            'due_at' => null,
            'completed_at' => null,
        ]);

        $deal = $deal->fresh()->loadAggregatesForHealth();

        $this->assertSame(['No next step scheduled'], $deal->reasons());
        $this->assertSame(DealHealth::AtRisk, $deal->healthScore());
    }

    public function test_a_completed_follow_up_does_not_count_as_a_next_step(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
        ]);
        Activity::factory()->for($this->user)->for($deal, 'subject')->create([
            'created_at' => now()->subDays(2),
            'due_at' => now()->addDays(3),
            'completed_at' => now(),
        ]);

        $this->assertSame(
            ['No next step scheduled'],
            $deal->fresh()->loadAggregatesForHealth()->reasons()
        );
    }

    public function test_closing_soon_while_still_early_is_critical_on_its_own(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'prospecting',
            'expected_close_date' => now()->addDays(3)->toDateString(),
        ]);
        Activity::factory()->for($this->user)->for($deal, 'subject')->create([
            'created_at' => now()->subDays(2),
            'due_at' => now()->addDays(1),
            'completed_at' => null,
        ]);

        $deal = $deal->fresh()->loadAggregatesForHealth();

        $this->assertCount(1, $deal->reasons());
        $this->assertStringContainsString('still in Prospecting', $deal->reasons()[0]);
        $this->assertSame(DealHealth::Critical, $deal->healthScore());
    }

    public function test_closing_soon_in_a_late_stage_does_not_fire(): void
    {
        $deal = $this->healthyDeal([
            'stage' => 'negotiation',
            'expected_close_date' => now()->addDays(3)->toDateString(),
        ]);

        $this->assertSame([], $deal->reasons());
    }

    public function test_a_deal_sitting_in_one_stage_fires_the_stage_signal(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
            'created_at' => now()->subDays(40),
            'updated_at' => now()->subDays(40),
        ]);
        // Recent activity and a booked next step, so only the stage clock fires.
        Activity::factory()->for($this->user)->for($deal, 'subject')->create([
            'created_at' => now()->subDays(1),
            'due_at' => now()->addDays(3),
            'completed_at' => null,
        ]);

        $reasons = $deal->fresh()->loadAggregatesForHealth()->reasons();

        $this->assertSame(['In Proposal for 40 days'], $reasons);
    }

    public function test_signals_accumulate_into_critical(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
            'created_at' => now()->subDays(40),
            'updated_at' => now()->subDays(40),
        ]);

        $deal = $deal->fresh()->loadAggregatesForHealth();

        // Stale (2) + no next step (1) + stuck in stage (1).
        $this->assertCount(3, $deal->reasons());
        $this->assertSame(DealHealth::Critical, $deal->healthScore());
    }

    public function test_won_and_lost_deals_have_no_health(): void
    {
        foreach (['won', 'lost'] as $stage) {
            $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
                'stage' => $stage,
                'created_at' => now()->subDays(90),
                'updated_at' => now()->subDays(90),
            ]);

            $deal = $deal->fresh()->loadAggregatesForHealth();

            $this->assertNull($deal->healthScore(), $stage);
            $this->assertSame([], $deal->reasons(), $stage);
        }
    }

    public function test_the_score_is_the_same_with_or_without_the_aggregates(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create(['stage' => 'proposal']);
        Activity::factory()->for($this->user)->for($deal, 'subject')->create(['created_at' => now()->subDays(20)]);

        $withAggregates = Deal::query()->withHealth()->find($deal->id);
        $without = Deal::query()->find($deal->id);

        $this->assertSame($withAggregates->healthScore(), $without->healthScore());
        $this->assertSame($withAggregates->reasons(), $without->reasons());
    }

    public function test_the_pipeline_and_index_query_counts_do_not_scale_with_deal_count(): void
    {
        $this->actingAs($this->user);

        $counts = [];

        foreach ([3, 30] as $total) {
            Activity::query()->delete();
            Deal::query()->delete();

            for ($i = 0; $i < $total; $i++) {
                $deal = Deal::factory()->for($this->user)->for($this->customer)->create(['stage' => 'proposal']);
                Activity::factory()->for($this->user)->for($deal, 'subject')->create();
            }

            foreach (['/pipeline', '/deals'] as $url) {
                $this->app->forgetScopedInstances();
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->get($url)->assertOk();
                $counts[$url][$total] = count(DB::getQueryLog());
                DB::disableQueryLog();
            }
        }

        $this->assertSame($counts['/pipeline'][3], $counts['/pipeline'][30], 'pipeline scales with deal count');
        $this->assertSame($counts['/deals'][3], $counts['/deals'][30], 'deals index scales with deal count');

        // And the dot really is on the page, so the counts above mean something.
        $this->assertStringContainsString('rounded-full bg-', $this->get('/pipeline')->getContent());
    }

    // ------------------------------------------------- stage_changed_at

    public function test_a_new_deal_starts_its_stage_clock_at_creation(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)
            ->create(['stage' => 'proposal', 'created_at' => now()->subDays(40)]);

        $this->assertTrue(
            $deal->fresh()->stage_changed_at->isSameDay(now()->subDays(40)),
            'a backdated deal should not have its clock start today'
        );
    }

    public function test_changing_the_stage_restarts_the_clock(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)
            ->create(['stage' => 'proposal', 'created_at' => now()->subDays(40)]);

        $deal->update(['stage' => 'negotiation']);

        $this->assertTrue($deal->fresh()->stage_changed_at->isToday());
    }

    public function test_an_unrelated_edit_does_not_restart_the_clock(): void
    {
        // The whole point of the column: editing a title used to reset
        // updated_at and hide a deal that had genuinely gone nowhere.
        $deal = Deal::factory()->for($this->user)->for($this->customer)
            ->create(['stage' => 'proposal', 'created_at' => now()->subDays(40)]);

        $deal->update(['title' => 'Renamed but not moved']);

        $fresh = $deal->fresh()->loadAggregatesForHealth();

        $this->assertTrue($fresh->stage_changed_at->isSameDay(now()->subDays(40)));
        $this->assertContains('In Proposal for 40 days', $fresh->reasons());
    }

    public function test_the_stage_signal_alone_is_at_risk_and_pairs_into_critical(): void
    {
        $deal = Deal::factory()->for($this->user)->for($this->customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonths(3)->toDateString(),
            'created_at' => now()->subDays(40),
        ]);
        Activity::factory()->for($this->user)->for($deal, 'subject')->create([
            'created_at' => now()->subDay(),
            'due_at' => now()->addDays(3),
            'completed_at' => null,
        ]);

        // Stuck alone is worth 2: at risk, not yet critical.
        $this->assertSame(DealHealth::AtRisk, $deal->fresh()->loadAggregatesForHealth()->healthScore());

        // Losing the next step adds 1 and tips it over.
        Activity::query()->update(['due_at' => null]);

        $this->assertSame(DealHealth::Critical, $deal->fresh()->loadAggregatesForHealth()->healthScore());
    }
}
