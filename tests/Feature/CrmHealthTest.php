<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use App\Services\CrmHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function report(?User $for = null): array
    {
        return app(CrmHealthService::class)->report($for ?? $this->user);
    }

    private function issue(string $key, ?User $for = null): ?array
    {
        foreach ($this->report($for)['issues'] as $issue) {
            if ($issue['key'] === $key) {
                return $issue;
            }
        }

        return null;
    }

    /** A customer with nothing wrong: reachable, with a reachable contact. */
    private function goodCustomer(): Customer
    {
        $customer = Customer::factory()->for($this->user)
            ->create(['email' => 'ops@good.test', 'phone' => '0100 000 000']);

        Contact::factory()->for($customer)->create([
            'first_name' => 'Good', 'last_name' => 'Contact',
            'email' => 'good@good.test', 'phone' => '0100 111 111',
        ]);

        return $customer;
    }

    /** An open deal with nothing wrong: recent activity, next step, close date. */
    private function goodDeal(Customer $customer): Deal
    {
        $deal = Deal::factory()->for($this->user)->for($customer)->create([
            'stage' => 'proposal',
            'expected_close_date' => now()->addMonth()->toDateString(),
        ]);

        Activity::factory()->for($this->user)->for($deal, 'subject')->create([
            'created_at' => now()->subDay(),
            'due_at' => now()->addDays(3),
            'completed_at' => null,
        ]);

        return $deal;
    }

    // ------------------------------------------------------------ each check

    public function test_it_detects_customers_with_no_email_or_phone(): void
    {
        $this->goodCustomer();
        Customer::factory()->for($this->user)->create(['email' => null, 'phone' => null]);
        // Empty strings are just as unreachable as nulls.
        Customer::factory()->for($this->user)->create(['email' => '', 'phone' => '']);
        // One contactable detail is enough to pass.
        Customer::factory()->for($this->user)->create(['email' => null, 'phone' => '0100 222 222']);

        $this->assertSame(2, $this->issue('unreachable_customers')['count']);
    }

    public function test_it_detects_customers_with_no_contacts(): void
    {
        $this->goodCustomer();
        Customer::factory()->for($this->user)->count(3)->create();

        $this->assertSame(3, $this->issue('customers_without_contacts')['count']);
    }

    public function test_it_detects_open_deals_with_no_next_action(): void
    {
        $customer = $this->goodCustomer();
        $this->goodDeal($customer);

        $bare = Deal::factory()->for($this->user)->for($customer)->create(['stage' => 'proposal']);
        // A completed follow-up is not a next step.
        $done = Deal::factory()->for($this->user)->for($customer)->create(['stage' => 'proposal']);
        Activity::factory()->for($this->user)->for($done, 'subject')
            ->create(['due_at' => now()->addDay(), 'completed_at' => now()]);
        // Closed deals are out of scope.
        Deal::factory()->for($this->user)->for($customer)->create(['stage' => 'won']);

        $this->assertSame(2, $this->issue('deals_without_next_step')['count']);
    }

    public function test_it_detects_stale_open_deals(): void
    {
        $customer = $this->goodCustomer();
        $this->goodDeal($customer);

        $stale = Deal::factory()->for($this->user)->for($customer)->create(['stage' => 'proposal']);
        Activity::factory()->for($this->user)->for($stale, 'subject')->create(['created_at' => now()->subDays(45)]);

        $this->assertSame(1, $this->issue('stale_deals')['count']);
    }

    public function test_it_detects_leads_left_in_new(): void
    {
        Lead::factory()->for($this->user)->create(['status' => 'new', 'created_at' => now()->subDays(20)]);
        Lead::factory()->for($this->user)->create(['status' => 'new', 'created_at' => now()->subDay()]);
        Lead::factory()->for($this->user)->create(['status' => 'contacted', 'created_at' => now()->subDays(90)]);

        $this->assertSame(1, $this->issue('neglected_leads')['count']);
    }

    public function test_it_detects_contacts_with_no_email_or_phone(): void
    {
        $customer = $this->goodCustomer();
        Contact::factory()->for($customer)->create([
            'first_name' => 'Silent', 'last_name' => 'Partner', 'email' => null, 'phone' => null,
        ]);

        $this->assertSame(1, $this->issue('unreachable_contacts')['count']);
    }

    public function test_it_detects_duplicate_contacts_by_email_and_by_name(): void
    {
        $customer = $this->goodCustomer();

        // Same email, different names.
        Contact::factory()->for($customer)->create(['first_name' => 'A', 'last_name' => 'One', 'email' => 'same@dup.test']);
        Contact::factory()->for($customer)->create(['first_name' => 'B', 'last_name' => 'Two', 'email' => 'SAME@dup.test']);

        // Same name, different emails, and on a different customer of the same user.
        $other = Customer::factory()->for($this->user)->create();
        Contact::factory()->for($customer)->create(['first_name' => 'Jane', 'last_name' => 'Roe', 'email' => 'jr1@dup.test']);
        Contact::factory()->for($other)->create(['first_name' => 'jane', 'last_name' => 'ROE', 'email' => 'jr2@dup.test']);

        $this->assertSame(4, $this->issue('duplicate_contacts')['count']);
    }

    public function test_contacts_with_no_email_are_not_duplicates_of_each_other(): void
    {
        $customer = $this->goodCustomer();
        Contact::factory()->for($customer)->create(['first_name' => 'Ann', 'last_name' => 'Alpha', 'email' => null]);
        Contact::factory()->for($customer)->create(['first_name' => 'Bea', 'last_name' => 'Beta', 'email' => null]);

        $this->assertNull($this->issue('duplicate_contacts'));
    }

    public function test_it_detects_open_deals_with_no_expected_close_date(): void
    {
        $customer = $this->goodCustomer();
        $this->goodDeal($customer);

        Deal::factory()->for($this->user)->for($customer)
            ->create(['stage' => 'proposal', 'expected_close_date' => null]);
        Deal::factory()->for($this->user)->for($customer)
            ->create(['stage' => 'won', 'expected_close_date' => null]);

        $this->assertSame(1, $this->issue('deals_without_close_date')['count']);
    }

    // ------------------------------------------------------------- scoring

    public function test_a_perfect_dataset_scores_one_hundred(): void
    {
        $customer = $this->goodCustomer();
        $this->goodDeal($customer);
        Lead::factory()->for($this->user)->create(['status' => 'contacted']);

        $report = $this->report();

        $this->assertSame(100, $report['score']);
        $this->assertSame([], $report['issues']);
    }

    public function test_an_empty_crm_scores_one_hundred(): void
    {
        $this->assertSame(100, $this->report()['score']);
    }

    public function test_the_score_falls_as_problems_appear(): void
    {
        $this->goodCustomer();
        $perfect = $this->report()['score'];

        Customer::factory()->for($this->user)->count(2)->create(['email' => null, 'phone' => null]);
        $worse = $this->report()['score'];

        $this->assertSame(100, $perfect);
        $this->assertLessThan($perfect, $worse);
        $this->assertGreaterThanOrEqual(0, $worse);
    }

    public function test_the_score_is_a_whole_number(): void
    {
        $this->goodCustomer();
        Customer::factory()->for($this->user)->count(2)->create(['email' => null, 'phone' => null]);

        $this->assertIsInt($this->report()['score']);
    }

    public function test_another_users_bad_data_does_not_affect_this_users_score(): void
    {
        $this->goodCustomer();

        $other = User::factory()->create();
        $otherCustomer = Customer::factory()->for($other)->create(['email' => null, 'phone' => null]);
        Contact::factory()->for($otherCustomer)->create(['first_name' => 'Dup', 'last_name' => 'Licate', 'email' => 'd@x.test']);
        Contact::factory()->for($otherCustomer)->create(['first_name' => 'Dup', 'last_name' => 'Licate', 'email' => 'd@x.test']);
        Lead::factory()->for($other)->create(['status' => 'new', 'created_at' => now()->subDays(60)]);
        Deal::factory()->for($other)->for($otherCustomer)->create(['stage' => 'proposal', 'expected_close_date' => null]);

        $report = $this->report();

        $this->assertSame(100, $report['score']);
        $this->assertSame([], $report['issues']);

        // And the other user does see their own problems.
        $this->assertLessThan(100, $this->report($other)['score']);
    }

    // ---------------------------------------------------------------- page

    public function test_the_page_renders_with_its_review_links(): void
    {
        $this->goodCustomer();
        Customer::factory()->for($this->user)->create(['email' => null, 'phone' => null]);

        $html = $this->actingAs($this->user)->get(route('health'))->assertOk()->getContent();

        $this->assertStringContainsString('Customers with no email or phone', $html);
        $this->assertStringContainsString('Review', $html);
        $this->assertStringContainsString('filter=unreachable', $html);
    }

    public function test_the_page_says_so_plainly_when_nothing_is_wrong(): void
    {
        $this->goodCustomer();

        $html = $this->actingAs($this->user)->get(route('health'))->assertOk()->getContent();

        $this->assertStringContainsString('Nothing to fix', $html);
    }

    public function test_review_links_land_on_exactly_the_affected_records(): void
    {
        $this->goodCustomer();
        Customer::factory()->for($this->user)->create([
            'company_name' => 'Unreachable Ltd', 'email' => null, 'phone' => null,
        ]);

        $html = $this->actingAs($this->user)
            ->get(route('customers.index', ['filter' => 'unreachable']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Unreachable Ltd', $html);
        $this->assertStringNotContainsString('ops@good.test', $html);
    }

    public function test_the_page_costs_a_query_per_check_plus_its_totals(): void
    {
        $customer = $this->goodCustomer();
        $this->goodDeal($customer);

        foreach (range(1, 20) as $i) {
            Customer::factory()->for($this->user)->create(['email' => null, 'phone' => null]);
            Lead::factory()->for($this->user)->create(['status' => 'new', 'created_at' => now()->subDays(30)]);
            Deal::factory()->for($this->user)->for($customer)->create(['stage' => 'proposal']);
        }

        $this->actingAs($this->user);
        $this->app->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('health'))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // 8 checks + 5 population counts + the layout's own header query.
        // Fixed regardless of how many records exist.
        $this->assertSame(14, count($queries));
    }
}
