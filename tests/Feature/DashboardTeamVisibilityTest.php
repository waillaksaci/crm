<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The dashboard and its attention panel read the team's records, so every
 * figure and every section includes a teammate's and excludes another team's.
 * The header bell is the exception: it stays personal, on activities.user_id.
 */
class DashboardTeamVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected User $me;

    protected User $teammate;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        // Mid-morning, so "due later today" and "this month" cannot flip when
        // the suite happens to run near midnight or on the first of the month.
        $this->travelTo(now()->startOfDay()->addHours(9));

        $team = Team::factory()->create();
        $this->me = User::factory()->for($team)->create();
        $this->teammate = User::factory()->for($team)->create();
        $this->outsider = User::factory()->create();
    }

    protected function dashboard(): TestResponse
    {
        return $this->actingAs($this->me)->get(route('dashboard'))->assertOk();
    }

    /** An open deal with a recent log, so it is not stale unless a test says so. */
    protected function deal(User $owner, string $title, array $attributes = []): Deal
    {
        return Deal::factory()
            ->for($owner)
            ->for(Customer::factory()->for($owner))
            ->create(array_merge(['title' => $title, 'stage' => 'proposal', 'value' => 100, 'expected_close_date' => null], $attributes));
    }

    protected function log(User $owner, $subject, array $attributes = []): Activity
    {
        return Activity::factory()->for($owner)->for($subject, 'subject')->create(array_merge(['created_at' => now()->subDay()], $attributes));
    }

    /**
     * The bodies listed in the bell's dropdown, one entry per row per render
     * (the header and the mobile navigation each render the bell). Read from
     * the bell's own rows, since the same text also appears in the attention
     * card and the recent-activity feed.
     *
     * @return array<int, string>
     */
    protected function bellBodies(TestResponse $response): array
    {
        preg_match_all('/data-overdue-row.*?<p\b[^>]*>(.*?)<\/p>/s', $response->getContent(), $matches);

        return array_map('trim', $matches[1]);
    }

    // ---------------------------------------------------------------- metrics

    public function test_customer_counts_include_a_teammates_customers(): void
    {
        Customer::factory()->for($this->me)->create(['status' => 'active']);
        Customer::factory()->for($this->teammate)->create(['status' => 'active']);
        Customer::factory()->for($this->teammate)->create(['status' => 'inactive']);
        Customer::factory()->for($this->outsider)->count(2)->create(['status' => 'active']);

        $this->dashboard()
            ->assertViewHas('totalCustomers', 3)
            ->assertViewHas('activeCustomers', 2);
    }

    public function test_pipeline_and_won_totals_include_a_teammates_deals(): void
    {
        $this->deal($this->me, 'Mine open', ['stage' => 'proposal', 'value' => 100]);
        $this->deal($this->teammate, 'Teammate open', ['stage' => 'proposal', 'value' => 250]);
        $this->deal($this->outsider, 'Outsider open', ['stage' => 'proposal', 'value' => 999]);

        $this->deal($this->me, 'Mine won', ['stage' => 'won', 'value' => 1000]);
        $this->deal($this->teammate, 'Teammate won', ['stage' => 'won', 'value' => 500]);
        $this->deal($this->outsider, 'Outsider won', ['stage' => 'won', 'value' => 7000]);

        $response = $this->dashboard();

        $response->assertViewHas('openPipelineValue', 350.0);
        $response->assertViewHas('wonThisMonthCount', 2);
        $response->assertViewHas('wonThisMonthValue', 1500.0);
        $response->assertViewHas('pipelineTotal', 1850.0);

        $byStage = $response->viewData('dealsByStage');
        $this->assertSame(2, (int) $byStage['proposal']->count);
        $this->assertEquals(350, $byStage['proposal']->total);
        $this->assertSame(2, (int) $byStage['won']->count);
        $this->assertEquals(1500, $byStage['won']->total);
    }

    public function test_the_active_lead_count_includes_a_teammates_leads(): void
    {
        Lead::factory()->for($this->me)->create(['status' => 'new']);
        Lead::factory()->for($this->teammate)->create(['status' => 'contacted']);
        Lead::factory()->for($this->teammate)->create(['status' => 'converted']);
        Lead::factory()->for($this->teammate)->create(['status' => 'unqualified']);
        Lead::factory()->for($this->outsider)->count(3)->create(['status' => 'new']);

        $this->dashboard()->assertViewHas('activeLeadsCount', 2);
    }

    // ---------------------------------------------------------- attention panel

    public function test_stale_deals_include_a_teammates_and_exclude_another_teams(): void
    {
        // Nothing logged against any of them, so all three are stale.
        $this->deal($this->me, 'Mine stale');
        $this->deal($this->teammate, 'Teammate stale');
        $this->deal($this->outsider, 'Outsider stale');

        $titles = $this->dashboard()->viewData('staleDeals')->pluck('title')->all();

        $this->assertEqualsCanonicalizing(['Mine stale', 'Teammate stale'], $titles);
    }

    public function test_deals_closing_without_a_next_step_include_a_teammates_and_exclude_another_teams(): void
    {
        $soon = now()->addDays(3)->toDateString();

        foreach ([[$this->me, 'Mine closing'], [$this->teammate, 'Teammate closing'], [$this->outsider, 'Outsider closing']] as [$owner, $title]) {
            // A log from yesterday keeps it out of the stale list; no follow-up
            // is booked, so it belongs in this one.
            $this->log($owner, $this->deal($owner, $title, ['expected_close_date' => $soon]));
        }

        $titles = $this->dashboard()->viewData('closingWithoutNextStep')->pluck('title')->all();

        $this->assertEqualsCanonicalizing(['Mine closing', 'Teammate closing'], $titles);
    }

    public function test_neglected_leads_include_a_teammates_and_exclude_another_teams(): void
    {
        $old = now()->subDays(5);

        Lead::factory()->for($this->me)->create(['name' => 'Mine neglected', 'status' => 'new', 'created_at' => $old]);
        Lead::factory()->for($this->teammate)->create(['name' => 'Teammate neglected', 'status' => 'new', 'created_at' => $old]);
        Lead::factory()->for($this->outsider)->create(['name' => 'Outsider neglected', 'status' => 'new', 'created_at' => $old]);
        Lead::factory()->for($this->teammate)->create(['name' => 'Teammate fresh', 'status' => 'new']);

        $names = $this->dashboard()->viewData('neglectedLeads')->pluck('name')->all();

        $this->assertEqualsCanonicalizing(['Mine neglected', 'Teammate neglected'], $names);
    }

    public function test_the_overdue_card_counts_and_lists_the_whole_team(): void
    {
        $this->log($this->me, $this->deal($this->me, 'Mine'), ['body' => 'Mine overdue call'])->forceFill(['due_at' => now()->subDays(2)])->save();
        $this->log($this->teammate, $this->deal($this->teammate, 'Teammate'), ['body' => 'Teammate overdue call'])->forceFill(['due_at' => now()->subDays(3)])->save();
        $this->log($this->outsider, $this->deal($this->outsider, 'Outsider'), ['body' => 'Outsider overdue call'])->forceFill(['due_at' => now()->subDays(1)])->save();

        $response = $this->dashboard();

        $response->assertViewHas('overdueFollowUpsCount', 2);
        $this->assertEqualsCanonicalizing(
            ['Mine overdue call', 'Teammate overdue call'],
            $response->viewData('teamOverdueActivities')->pluck('body')->all(),
        );
        $response->assertSee('Teammate overdue call');
        $response->assertDontSee('Outsider overdue call');
    }

    public function test_the_due_today_section_includes_a_teammates_and_excludes_another_teams(): void
    {
        foreach ([[$this->me, 'Mine due today'], [$this->teammate, 'Teammate due today'], [$this->outsider, 'Outsider due today']] as [$owner, $body]) {
            $this->log($owner, $this->deal($owner, "Deal for {$body}"), ['body' => $body, 'due_at' => now()->addHours(3)]);
        }

        $bodies = $this->dashboard()->viewData('dueTodayActivities')->pluck('body')->all();

        $this->assertEqualsCanonicalizing(['Mine due today', 'Teammate due today'], $bodies);
    }

    // ------------------------------------------------------------------ lists

    public function test_recent_activity_includes_a_teammates_and_excludes_another_teams(): void
    {
        $this->log($this->me, $this->deal($this->me, 'A'), ['body' => 'Mine logged']);
        $this->log($this->teammate, $this->deal($this->teammate, 'B'), ['body' => 'Teammate logged']);
        $this->log($this->outsider, $this->deal($this->outsider, 'C'), ['body' => 'Outsider logged']);

        $bodies = $this->dashboard()->viewData('recentActivities')->pluck('body')->all();

        $this->assertEqualsCanonicalizing(['Mine logged', 'Teammate logged'], $bodies);
    }

    public function test_upcoming_deals_include_a_teammates_and_exclude_another_teams(): void
    {
        $date = now()->addDays(20)->toDateString();

        $this->deal($this->me, 'Mine upcoming', ['expected_close_date' => $date]);
        $this->deal($this->teammate, 'Teammate upcoming', ['expected_close_date' => $date]);
        $this->deal($this->outsider, 'Outsider upcoming', ['expected_close_date' => $date]);

        $titles = $this->dashboard()->viewData('upcomingDeals')->pluck('title')->all();

        $this->assertEqualsCanonicalizing(['Mine upcoming', 'Teammate upcoming'], $titles);
    }

    // ------------------------------------------------------- bell stays personal

    public function test_the_bell_counts_only_the_signed_in_users_overdue_follow_ups_while_the_card_counts_the_team(): void
    {
        $overdue = fn (User $owner, string $body) => $this->log($owner, $this->deal($owner, "Deal {$body}"), ['body' => $body])
            ->forceFill(['due_at' => now()->subDays(2)])->save();

        $overdue($this->me, 'Mine is late');
        $overdue($this->teammate, 'Teammate is late');
        $overdue($this->teammate, 'Teammate is also late');

        // What the header composer hands the bell, as the bell receives it.
        $bell = [];
        View::composer('layouts.header', function ($view) use (&$bell) {
            $bell = $view->getData();
        });

        $response = $this->dashboard();

        // The card: the team's three.
        $response->assertViewHas('overdueFollowUpsCount', 3);
        $this->assertCount(3, $response->viewData('teamOverdueActivities'));

        // The bell: only the user's own, in the data it is given...
        $this->assertSame(1, $bell['overdueCount']);
        $this->assertSame(['Mine is late'], $bell['overdueActivities']->pluck('body')->all());

        // ...and on the page it renders. The label says one, never three, and
        // every bell on the page lists the user's own follow-up and nothing
        // else. The page's team list has its own name, so it cannot be
        // mistaken for the bell's.
        $response->assertSee('1 overdue follow-up');
        $response->assertDontSee('3 overdue follow-ups');

        $bellBodies = $this->bellBodies($response);
        $renders = substr_count($response->getContent(), 'data-overdue-list');

        $this->assertGreaterThan(0, $renders);
        $this->assertSame(array_fill(0, $renders, 'Mine is late'), $bellBodies);
    }

    public function test_the_bell_is_empty_for_a_user_with_none_of_their_own_while_the_card_shows_the_teams(): void
    {
        $this->log($this->teammate, $this->deal($this->teammate, 'Theirs'), ['body' => 'Teammate is late'])
            ->forceFill(['due_at' => now()->subDays(2)])->save();

        $response = $this->dashboard();

        // The card has the teammate's follow-up; the bell has nothing.
        $response->assertViewHas('overdueFollowUpsCount', 1);
        $this->assertSame(['Teammate is late'], $response->viewData('teamOverdueActivities')->pluck('body')->all());

        $response->assertSee('No overdue follow-ups');
        $this->assertSame([], $this->bellBodies($response));
    }
}
