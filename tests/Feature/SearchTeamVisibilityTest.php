<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\View\View;
use Tests\TestCase;

/**
 * Search reads through the visibleTo scopes, so it finds a teammate's records
 * as well as the user's own, and never another team's.
 */
class SearchTeamVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected const TERM = 'Zephyr';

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

    /** One customer, contact, lead and deal for $owner, all matching the term. */
    protected function recordsFor(User $owner, string $label): void
    {
        $customer = Customer::factory()->for($owner)->create(['company_name' => self::TERM." Co {$label}"]);

        Contact::factory()->for($customer)->create(['first_name' => self::TERM, 'last_name' => $label]);
        Lead::factory()->for($owner)->create(['name' => self::TERM." Lead {$label}"]);
        Deal::factory()->for($owner)->for($customer)->create(['title' => self::TERM." Deal {$label}"]);
    }

    protected function search(string $term = self::TERM): View
    {
        return $this->actingAs($this->me)->get(route('search', ['q' => $term]))->assertOk()->original;
    }

    /** @return array<int, string> */
    protected function found(View $results, string $type, string $column): array
    {
        return $results->getData()[$type]->pluck($column)->all();
    }

    public function test_a_teammates_records_are_found_and_another_teams_are_not(): void
    {
        $this->recordsFor($this->me, 'mine');
        $this->recordsFor($this->teammate, 'teammates');
        $this->recordsFor($this->outsider, 'outsiders');

        $results = $this->search();

        $this->assertEqualsCanonicalizing(
            [self::TERM.' Co mine', self::TERM.' Co teammates'],
            $this->found($results, 'customers', 'company_name'),
        );
        $this->assertEqualsCanonicalizing(['mine', 'teammates'], $this->found($results, 'contacts', 'last_name'));
        $this->assertEqualsCanonicalizing(
            [self::TERM.' Lead mine', self::TERM.' Lead teammates'],
            $this->found($results, 'leads', 'name'),
        );
        $this->assertEqualsCanonicalizing(
            [self::TERM.' Deal mine', self::TERM.' Deal teammates'],
            $this->found($results, 'deals', 'title'),
        );
    }

    public function test_the_limit_of_five_per_type_holds_when_rows_are_split_across_the_team(): void
    {
        // Three of the user's and four of a teammate's match: seven in all.
        foreach (['m1', 'm2', 'm3'] as $label) {
            $this->recordsFor($this->me, $label);
        }
        foreach (['t1', 't2', 't3', 't4'] as $label) {
            $this->recordsFor($this->teammate, $label);
        }

        // The other team's sort ahead of everything in every type (names and
        // last names ascending, deal value descending), so a leak would take
        // slots in the five rather than hide below them.
        $customer = Customer::factory()->for($this->outsider)->create(['company_name' => 'A '.self::TERM.' outsider']);
        Contact::factory()->for($customer)->create(['first_name' => self::TERM, 'last_name' => 'Aaa']);
        Lead::factory()->for($this->outsider)->create(['name' => 'A '.self::TERM.' outsider']);
        Deal::factory()->for($this->outsider)->for($customer)->create(['title' => self::TERM.' outsider', 'value' => 999999]);

        $results = $this->search();

        foreach (['customers' => 'company_name', 'contacts' => 'last_name', 'leads' => 'name', 'deals' => 'title'] as $type => $column) {
            $names = $this->found($results, $type, $column);

            $this->assertCount(5, $names, "{$type} is not limited to five");
            $this->assertEmpty(
                array_filter($names, fn (string $name) => str_contains($name, 'outsider') || $name === 'Aaa'),
                "{$type} returned a record of another team",
            );
        }
    }

    public function test_a_contact_of_another_teams_customer_is_never_returned_even_when_its_own_fields_match(): void
    {
        // The customers' names do not match the term; only the contacts' do.
        Contact::factory()->for(Customer::factory()->for($this->me)->create(['company_name' => 'Unrelated Mine']))
            ->create(['first_name' => self::TERM, 'last_name' => 'mine']);
        Contact::factory()->for(Customer::factory()->for($this->teammate)->create(['company_name' => 'Unrelated Teammate']))
            ->create(['first_name' => self::TERM, 'last_name' => 'teammates']);
        Contact::factory()->for(Customer::factory()->for($this->outsider)->create(['company_name' => 'Unrelated Outsider']))
            ->create(['first_name' => self::TERM, 'last_name' => 'outsiders', 'email' => 'zephyr@outsider.test']);

        $results = $this->search();

        $this->assertEqualsCanonicalizing(['mine', 'teammates'], $this->found($results, 'contacts', 'last_name'));
        $this->assertSame([], $this->found($results, 'customers', 'company_name'));
    }
}
