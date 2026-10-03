<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Services\CrmHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The health report reads the team's records, so a teammate's bad data counts
 * against the user and another team's never does. The report has eight
 * checks and five population counts; each check is covered here.
 */
class CrmHealthTeamVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected User $me;

    protected User $teammate;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->create();
        $this->me = User::factory()->for($team)->create();
        $this->teammate = User::factory()->for($team)->create();
        $this->outsider = User::factory()->create();
    }

    /** @return array{score: int, issues: array<int, array<string, mixed>>, totals: array<string, int>} */
    protected function report(?User $for = null): array
    {
        return app(CrmHealthService::class)->report($for ?? $this->me);
    }

    protected function issueCount(string $key, ?User $for = null): int
    {
        foreach ($this->report($for)['issues'] as $issue) {
            if ($issue['key'] === $key) {
                return $issue['count'];
            }
        }

        return 0;
    }

    protected function reachableCustomer(User $owner, array $attributes = []): Customer
    {
        return Customer::factory()->for($owner)->create(array_merge(['email' => 'ops@example.test', 'phone' => '0100 000 000'], $attributes));
    }

    protected function unreachableCustomer(User $owner): Customer
    {
        return Customer::factory()->for($owner)->create(['email' => null, 'phone' => null]);
    }

    protected function contact(Customer $customer, array $attributes = []): Contact
    {
        return Contact::factory()->for($customer)->create(array_merge(['email' => fake()->unique()->safeEmail(), 'phone' => '0100 111 111'], $attributes));
    }

    protected function openDeal(User $owner, ?Customer $customer = null, array $attributes = []): Deal
    {
        return Deal::factory()
            ->for($owner)
            ->for($customer ?? $this->reachableCustomer($owner))
            ->create(array_merge(['stage' => 'proposal', 'expected_close_date' => null], $attributes));
    }

    // ------------------------------------------------------ the eight checks

    public function test_unreachable_customers_counts_a_teammates_and_not_another_teams(): void
    {
        $this->unreachableCustomer($this->me);
        $this->unreachableCustomer($this->teammate);
        $this->unreachableCustomer($this->outsider);
        $this->reachableCustomer($this->teammate);

        $this->assertSame(2, $this->issueCount('unreachable_customers'));
    }

    public function test_customers_without_contacts_counts_a_teammates_and_not_another_teams(): void
    {
        $this->reachableCustomer($this->me);
        $this->reachableCustomer($this->teammate);
        $this->reachableCustomer($this->outsider);
        $this->contact($this->reachableCustomer($this->teammate));

        $this->assertSame(2, $this->issueCount('customers_without_contacts'));
    }

    public function test_deals_without_a_next_step_counts_a_teammates_and_not_another_teams(): void
    {
        $this->openDeal($this->me);
        $this->openDeal($this->teammate);
        $this->openDeal($this->outsider);

        // A booked follow-up is a next step.
        $booked = $this->openDeal($this->teammate);
        Activity::factory()->for($this->teammate)->for($booked, 'subject')->upcoming()->create();

        $this->assertSame(2, $this->issueCount('deals_without_next_step'));
    }

    public function test_stale_deals_counts_a_teammates_and_not_another_teams(): void
    {
        $this->openDeal($this->me);
        $this->openDeal($this->teammate);
        $this->openDeal($this->outsider);

        $fresh = $this->openDeal($this->teammate);
        Activity::factory()->for($this->teammate)->for($fresh, 'subject')->create(['created_at' => now()->subDay()]);

        $this->assertSame(2, $this->issueCount('stale_deals'));
    }

    public function test_neglected_leads_counts_a_teammates_and_not_another_teams(): void
    {
        $old = now()->subDays(20);

        Lead::factory()->for($this->me)->create(['status' => 'new', 'created_at' => $old]);
        Lead::factory()->for($this->teammate)->create(['status' => 'new', 'created_at' => $old]);
        Lead::factory()->for($this->outsider)->create(['status' => 'new', 'created_at' => $old]);
        Lead::factory()->for($this->teammate)->create(['status' => 'new', 'created_at' => now()->subDay()]);

        $this->assertSame(2, $this->issueCount('neglected_leads'));
    }

    public function test_unreachable_contacts_counts_a_teammates_and_not_another_teams(): void
    {
        $blank = ['email' => null, 'phone' => null];

        $this->contact($this->reachableCustomer($this->me), $blank);
        $this->contact($this->reachableCustomer($this->teammate), $blank);
        $this->contact($this->reachableCustomer($this->outsider), $blank);
        $this->contact($this->reachableCustomer($this->teammate));

        $this->assertSame(2, $this->issueCount('unreachable_contacts'));
    }

    public function test_deals_without_a_close_date_counts_a_teammates_and_not_another_teams(): void
    {
        $this->openDeal($this->me);
        $this->openDeal($this->teammate);
        $this->openDeal($this->outsider);
        $this->openDeal($this->teammate, null, ['expected_close_date' => now()->addMonth()->toDateString()]);

        $this->assertSame(2, $this->issueCount('deals_without_close_date'));
    }

    public function test_the_population_counts_are_the_teams(): void
    {
        foreach ([$this->me, $this->teammate, $this->outsider] as $owner) {
            $customer = $this->reachableCustomer($owner);
            $this->contact($customer);
            $this->openDeal($owner, $customer);
            Deal::factory()->for($owner)->for($customer)->create(['stage' => 'won']);
            Lead::factory()->for($owner)->create();
        }

        $this->assertSame(
            ['customers' => 2, 'contacts' => 2, 'deals' => 4, 'open_deals' => 2, 'leads' => 2],
            $this->report()['totals'],
        );
    }

    // ------------------------------------------------------------- duplicates

    public function test_a_duplicate_pair_split_between_the_user_and_a_teammate_is_flagged(): void
    {
        $this->contact($this->reachableCustomer($this->me), ['email' => 'shared@example.test']);
        $this->contact($this->reachableCustomer($this->teammate), ['email' => 'shared@example.test']);

        // Both contacts of the pair are counted, as the check counts contacts.
        $this->assertSame(2, $this->issueCount('duplicate_contacts'));
    }

    public function test_a_duplicate_pair_between_two_teammates_is_flagged_for_the_user(): void
    {
        $other = User::factory()->for($this->teammate->team)->create();

        $this->contact($this->reachableCustomer($this->teammate), ['email' => 'shared@example.test']);
        $this->contact($this->reachableCustomer($other), ['email' => 'shared@example.test']);

        $this->assertSame(2, $this->issueCount('duplicate_contacts'));
    }

    public function test_a_duplicate_pair_by_name_is_found_across_the_team_too(): void
    {
        $name = ['first_name' => 'Jane', 'last_name' => 'Roe'];

        $this->contact($this->reachableCustomer($this->me), $name);
        $this->contact($this->reachableCustomer($this->teammate), array_merge($name, ['first_name' => 'JANE', 'last_name' => 'roe']));

        $this->assertSame(2, $this->issueCount('duplicate_contacts'));
    }

    public function test_a_duplicate_pair_split_across_two_teams_is_not_flagged(): void
    {
        // One contact on the user's team, its twin on another team: neither
        // team has a duplicate, because the twin is not among its contacts.
        $this->contact($this->reachableCustomer($this->teammate), ['email' => 'shared@example.test']);
        $this->contact($this->reachableCustomer($this->outsider), ['email' => 'shared@example.test']);

        $this->assertSame(0, $this->issueCount('duplicate_contacts'));
        $this->assertSame(0, $this->issueCount('duplicate_contacts', $this->outsider));
    }

    public function test_a_pair_that_only_the_other_team_holds_does_not_count_for_the_user(): void
    {
        $another = User::factory()->create();

        $this->contact($this->reachableCustomer($this->outsider), ['email' => 'theirs@example.test']);
        $this->contact($this->reachableCustomer($another), ['email' => 'theirs@example.test']);
        $this->contact($this->reachableCustomer($this->me), ['email' => 'mine-alone@example.test']);

        $this->assertSame(0, $this->issueCount('duplicate_contacts'));
    }

    // ------------------------------------------------------ links and the score

    /** One of each kind of problem, for a user, with one flagged contact per customer. */
    protected function problemsFor(User $owner, string $sharedEmail): void
    {
        $this->unreachableCustomer($owner);
        $this->reachableCustomer($owner);

        // Each customer carries a single flagged contact, because the report
        // counts contacts and the page it links to lists customers.
        $this->contact($this->reachableCustomer($owner), ['email' => null, 'phone' => null]);
        $this->contact($this->reachableCustomer($owner), ['email' => $sharedEmail]);

        $this->openDeal($owner);
        Lead::factory()->for($owner)->create(['status' => 'new', 'created_at' => now()->subDays(20)]);
    }

    public function test_every_review_link_lists_as_many_rows_as_the_report_counts_for_a_team(): void
    {
        $this->problemsFor($this->me, 'shared-team@example.test');
        $this->problemsFor($this->teammate, 'shared-team@example.test');
        $this->problemsFor($this->outsider, 'shared-theirs@example.test');
        $this->problemsFor(User::factory()->for($this->outsider->team)->create(), 'shared-theirs@example.test');

        $issues = $this->actingAs($this->me)->get(route('health'))->assertOk()->viewData('issues');

        // Every check has something to report, so none is skipped below.
        $this->assertEqualsCanonicalizing([
            'unreachable_customers', 'customers_without_contacts', 'deals_without_next_step', 'stale_deals',
            'neglected_leads', 'unreachable_contacts', 'duplicate_contacts', 'deals_without_close_date',
        ], array_column($issues, 'key'));

        foreach ($issues as $issue) {
            $listed = $this->actingAs($this->me)
                ->get($issue['route'])
                ->assertOk()
                ->viewData(ltrim(parse_url($issue['route'], PHP_URL_PATH), '/'))
                ->total();

            $this->assertSame($issue['count'], $listed, "{$issue['key']}: the report says {$issue['count']}, its link lists {$listed}");
            $this->assertGreaterThan(0, $listed, $issue['key']);
        }
    }

    public function test_the_score_reflects_the_teams_data(): void
    {
        // A team of two where one member's customer is unreachable...
        $this->contact($this->reachableCustomer($this->me));
        $this->contact($this->unreachableCustomer($this->teammate));

        // ...scores exactly as one user holding the same two customers does.
        $solo = User::factory()->create();
        $this->contact($this->reachableCustomer($solo));
        $this->contact($this->unreachableCustomer($solo));

        $score = $this->report()['score'];

        $this->assertLessThan(100, $score);
        $this->assertSame($this->report($solo)['score'], $score);
        $this->assertSame($score, $this->report($this->teammate)['score']);
    }

    public function test_the_score_is_unaffected_by_another_teams_data(): void
    {
        $this->contact($this->reachableCustomer($this->me));
        $this->contact($this->unreachableCustomer($this->teammate));

        $before = $this->report();

        foreach (range(1, 6) as $i) {
            $this->problemsFor($this->outsider, "noise{$i}@example.test");
        }

        $after = $this->report();

        $this->assertSame($before['score'], $after['score']);
        $this->assertSame($before['totals'], $after['totals']);
        $this->assertSame($before['issues'], $after['issues']);
    }
}
