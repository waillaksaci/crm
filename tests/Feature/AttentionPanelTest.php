<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttentionPanelTest extends TestCase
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
     * Just the panel's markup. Deal titles and lead names also appear in the
     * Recent Activity and Upcoming Deals cards, so asserting against the whole
     * page would pass on the wrong card.
     */
    private function panel(?User $as = null): string
    {
        $this->app->forgetScopedInstances();

        $html = $this->actingAs($as ?? $this->user)
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $start = strpos($html, 'Needs attention');
        $end = strpos($html, 'Pipeline by Stage');

        $this->assertNotFalse($start, 'attention panel not rendered');
        $this->assertGreaterThan($start, $end, 'panel should sit above the pipeline card');

        return substr($html, $start, $end - $start);
    }

    /**
     * The factory randomises expected_close_date across six months, so a deal
     * would occasionally land inside the closing-soon window and show up in
     * tests about staleness. Pinned far out unless a test says otherwise.
     */
    private function deal(array $attributes = []): Deal
    {
        return Deal::factory()->for($this->user)->for($this->customer)->create(array_merge([
            'expected_close_date' => now()->addMonths(6)->toDateString(),
        ], $attributes));
    }

    private function logActivity(Deal $deal, array $attributes = []): Activity
    {
        return Activity::factory()->for($this->user)->for($deal, 'subject')->create($attributes);
    }

    // ---------------------------------------------------------------- stale

    public function test_an_open_deal_untouched_for_a_fortnight_is_listed_with_its_value_and_age(): void
    {
        $deal = $this->deal([
            'stage' => 'proposal',
            'value' => 84000,
            'title' => 'Manufacturing package for Acme',
        ]);
        $this->logActivity($deal, ['created_at' => now()->subDays(16)]);

        $panel = $this->panel();

        $this->assertStringContainsString('Manufacturing package for Acme', $panel);
        $this->assertStringContainsString('$84,000', $panel);
        $this->assertStringContainsString('no activity for 16 days', $panel);
        $this->assertStringContainsString(route('deals.show', $deal), $panel);
    }

    public function test_an_open_deal_with_no_activity_at_all_is_stale(): void
    {
        $this->deal(['stage' => 'prospecting', 'title' => 'Never touched deal']);

        $panel = $this->panel();

        $this->assertStringContainsString('Never touched deal', $panel);
        $this->assertStringContainsString('no activity ever logged', $panel);
    }

    public function test_stale_deals_are_ordered_by_value_descending(): void
    {
        $this->deal(['stage' => 'proposal', 'value' => 1000, 'title' => 'Small stale deal']);
        $this->deal(['stage' => 'proposal', 'value' => 90000, 'title' => 'Large stale deal']);
        $this->deal(['stage' => 'proposal', 'value' => 45000, 'title' => 'Medium stale deal']);

        $panel = $this->panel();

        $this->assertLessThan(strpos($panel, 'Medium stale deal'), strpos($panel, 'Large stale deal'));
        $this->assertLessThan(strpos($panel, 'Small stale deal'), strpos($panel, 'Medium stale deal'));
    }

    public function test_a_deal_touched_within_the_fortnight_is_not_stale(): void
    {
        $deal = $this->deal(['stage' => 'proposal', 'title' => 'Recently worked deal']);
        $this->logActivity($deal, ['created_at' => now()->subDays(3)]);

        $this->assertStringNotContainsString('Recently worked deal', $this->panel());
    }

    public function test_won_and_lost_deals_are_never_stale(): void
    {
        $this->deal(['stage' => 'won', 'title' => 'Closed won deal']);
        $this->deal(['stage' => 'lost', 'title' => 'Closed lost deal']);

        $panel = $this->panel();

        $this->assertStringNotContainsString('Closed won deal', $panel);
        $this->assertStringNotContainsString('Closed lost deal', $panel);
    }

    public function test_a_stale_eligible_deal_with_an_upcoming_follow_up_is_not_stale(): void
    {
        // Nothing logged in a fortnight, but a call is already booked: someone
        // is on it, so it must not be reported as neglected.
        $deal = $this->deal(['stage' => 'proposal', 'title' => 'Cold but booked deal']);
        $this->logActivity($deal, [
            'created_at' => now()->subDays(30),
            'due_at' => now()->addDays(2),
            'completed_at' => null,
        ]);

        $panel = $this->panel();

        $this->assertStringNotContainsString('no activity ever logged', $panel);
        $this->assertStringNotContainsString('Cold but booked deal', $panel);
    }

    public function test_a_completed_follow_up_does_not_rescue_a_stale_deal(): void
    {
        $deal = $this->deal(['stage' => 'proposal', 'title' => 'Cold and finished deal']);
        $this->logActivity($deal, [
            'created_at' => now()->subDays(30),
            'due_at' => now()->addDays(2),
            'completed_at' => now()->subDay(),
        ]);

        $this->assertStringContainsString('Cold and finished deal', $this->panel());
    }

    // -------------------------------------------------------- closing soon

    public function test_a_deal_closing_within_a_week_without_a_next_step_is_listed(): void
    {
        $deal = $this->deal([
            'stage' => 'negotiation',
            'value' => 12000,
            'title' => 'Acme renewal',
            'expected_close_date' => now()->addDays(4)->toDateString(),
        ]);
        // Recent activity, so it is not caught by the stale rule instead.
        $this->logActivity($deal, ['created_at' => now()->subDay()]);

        $panel = $this->panel();

        $this->assertStringContainsString('Acme renewal', $panel);
        $this->assertStringContainsString('$12,000', $panel);
        $this->assertStringContainsString('no next step', $panel);
    }

    public function test_a_deal_closing_soon_with_a_next_step_booked_is_not_listed(): void
    {
        $deal = $this->deal([
            'stage' => 'negotiation',
            'title' => 'Planned renewal',
            'expected_close_date' => now()->addDays(3)->toDateString(),
        ]);
        $this->logActivity($deal, [
            'created_at' => now()->subDay(),
            'due_at' => now()->addDay(),
            'completed_at' => null,
        ]);

        $this->assertStringNotContainsString('Planned renewal', $this->panel());
    }

    public function test_a_deal_closing_beyond_a_week_is_not_listed(): void
    {
        $deal = $this->deal([
            'stage' => 'negotiation',
            'title' => 'Distant renewal',
            'expected_close_date' => now()->addDays(20)->toDateString(),
        ]);
        $this->logActivity($deal, ['created_at' => now()->subDay()]);

        $this->assertStringNotContainsString('Distant renewal', $this->panel());
    }

    // ------------------------------------------------------ neglected leads

    public function test_a_lead_left_in_new_for_three_days_is_listed(): void
    {
        $lead = Lead::factory()->for($this->user)->create([
            'status' => 'new',
            'name' => 'Jane Neglected',
            'created_at' => now()->subDays(6),
        ]);

        $panel = $this->panel();

        $this->assertStringContainsString('Jane Neglected', $panel);
        $this->assertStringContainsString('still new after 6 days', $panel);
        $this->assertStringContainsString(route('leads.show', $lead), $panel);
    }

    public function test_a_lead_created_today_is_not_neglected(): void
    {
        Lead::factory()->for($this->user)->create([
            'status' => 'new',
            'name' => 'Brand New Lead',
            'created_at' => now(),
        ]);

        $this->assertStringNotContainsString('Brand New Lead', $this->panel());
    }

    public function test_a_lead_that_has_moved_past_new_is_not_neglected(): void
    {
        Lead::factory()->for($this->user)->create([
            'status' => 'contacted',
            'name' => 'Already Contacted Lead',
            'created_at' => now()->subDays(30),
        ]);

        $this->assertStringNotContainsString('Already Contacted Lead', $this->panel());
    }

    // ------------------------------------------------------------ ownership

    public function test_another_users_records_never_appear(): void
    {
        $other = User::factory()->create();
        $otherCustomer = Customer::factory()->for($other)->create();

        Deal::factory()->for($other)->for($otherCustomer)->create([
            'stage' => 'proposal', 'title' => 'Someone elses stale deal',
            'expected_close_date' => now()->addMonths(6)->toDateString(),
        ]);
        Deal::factory()->for($other)->for($otherCustomer)->create([
            'stage' => 'negotiation', 'title' => 'Someone elses closing deal',
            'expected_close_date' => now()->addDays(2)->toDateString(),
        ]);
        Lead::factory()->for($other)->create([
            'status' => 'new', 'name' => 'Someone elses lead', 'created_at' => now()->subDays(10),
        ]);

        $panel = $this->panel();

        $this->assertStringContainsString('Nothing needs attention right now.', $panel);
        $this->assertStringNotContainsString('Someone elses stale deal', $panel);
        $this->assertStringNotContainsString('Someone elses closing deal', $panel);
        $this->assertStringNotContainsString('Someone elses lead', $panel);
    }

    // ------------------------------------------------------ count and empty

    public function test_the_panel_counts_what_it_lists(): void
    {
        $this->deal(['stage' => 'proposal', 'title' => 'Stale one']);
        $this->deal(['stage' => 'proposal', 'title' => 'Stale two']);
        Lead::factory()->for($this->user)->create(['status' => 'new', 'created_at' => now()->subDays(5)]);

        $this->assertStringContainsString('3 things need attention', $this->panel());
    }

    public function test_a_clean_account_shows_the_empty_state(): void
    {
        $panel = $this->panel();

        $this->assertStringContainsString('Nothing needs attention right now.', $panel);
        $this->assertStringNotContainsString('things need attention', $panel);
    }
}
