<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisibleToScopeTest extends TestCase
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

    /**
     * Asserts a model's visibleTo() returns exactly the first two records (the
     * user's own and a teammate's) and not the third (another team's), for
     * the user and for their teammate alike.
     */
    protected function assertSeesTeamNotOutsider(string $model, Model $mine, Model $theirs, Model $outsiders): void
    {
        $expected = [$mine->id, $theirs->id];

        $this->assertEqualsCanonicalizing($expected, $model::visibleTo($this->me)->pluck("{$mine->getTable()}.id")->all(), 'for the user');
        $this->assertEqualsCanonicalizing($expected, $model::visibleTo($this->teammate)->pluck("{$mine->getTable()}.id")->all(), 'for the teammate');
        $this->assertNotContains($outsiders->id, $model::visibleTo($this->me)->pluck("{$mine->getTable()}.id")->all());
        $this->assertSame([$outsiders->id], $model::visibleTo($this->outsider)->pluck("{$mine->getTable()}.id")->all(), 'for the outsider');
    }

    public function test_customers_visible_to_a_user_are_their_teams(): void
    {
        $this->assertSeesTeamNotOutsider(
            Customer::class,
            Customer::factory()->for($this->me)->create(),
            Customer::factory()->for($this->teammate)->create(),
            Customer::factory()->for($this->outsider)->create(),
        );
    }

    public function test_leads_visible_to_a_user_are_their_teams(): void
    {
        $this->assertSeesTeamNotOutsider(
            Lead::class,
            Lead::factory()->for($this->me)->create(),
            Lead::factory()->for($this->teammate)->create(),
            Lead::factory()->for($this->outsider)->create(),
        );
    }

    public function test_deals_visible_to_a_user_are_their_teams(): void
    {
        $this->assertSeesTeamNotOutsider(
            Deal::class,
            Deal::factory()->for($this->me)->for(Customer::factory()->for($this->me))->create(),
            Deal::factory()->for($this->teammate)->for(Customer::factory()->for($this->teammate))->create(),
            Deal::factory()->for($this->outsider)->for(Customer::factory()->for($this->outsider))->create(),
        );
    }

    public function test_activities_visible_to_a_user_are_their_teams(): void
    {
        $this->assertSeesTeamNotOutsider(
            Activity::class,
            Activity::factory()->for($this->me)->for(Customer::factory()->for($this->me), 'subject')->create(),
            Activity::factory()->for($this->teammate)->for(Customer::factory()->for($this->teammate), 'subject')->create(),
            Activity::factory()->for($this->outsider)->for(Customer::factory()->for($this->outsider), 'subject')->create(),
        );
    }

    public function test_contacts_visible_to_a_user_are_those_of_their_teams_customers(): void
    {
        $this->assertSeesTeamNotOutsider(
            Contact::class,
            Contact::factory()->for(Customer::factory()->for($this->me))->create(),
            Contact::factory()->for(Customer::factory()->for($this->teammate))->create(),
            Contact::factory()->for(Customer::factory()->for($this->outsider))->create(),
        );
    }

    public function test_the_scope_composes_with_other_constraints_and_count(): void
    {
        // One record of each kind per user, differing in the column filtered on,
        // so a scope that dropped the other constraint would show in the counts.
        $customers = [
            Customer::factory()->for($this->me)->create(['status' => 'active']),
            Customer::factory()->for($this->teammate)->create(['status' => 'inactive']),
            Customer::factory()->for($this->outsider)->create(['status' => 'active']),
        ];
        $this->assertSame(2, Customer::visibleTo($this->me)->count());
        $this->assertSame(1, Customer::visibleTo($this->me)->where('status', 'active')->count());
        $this->assertSame(1, Customer::where('status', 'active')->visibleTo($this->me)->count());

        Lead::factory()->for($this->me)->create(['status' => 'new']);
        Lead::factory()->for($this->teammate)->create(['status' => 'qualified']);
        Lead::factory()->for($this->outsider)->create(['status' => 'new']);
        $this->assertSame(2, Lead::visibleTo($this->me)->count());
        $this->assertSame(1, Lead::visibleTo($this->me)->where('status', 'new')->count());

        Deal::factory()->for($this->me)->for($customers[0])->create(['stage' => 'won']);
        Deal::factory()->for($this->teammate)->for($customers[1])->create(['stage' => 'lost']);
        Deal::factory()->for($this->outsider)->for($customers[2])->create(['stage' => 'won']);
        $this->assertSame(2, Deal::visibleTo($this->me)->count());
        $this->assertSame(1, Deal::visibleTo($this->me)->where('stage', 'won')->count());

        Activity::factory()->for($this->me)->for($customers[0], 'subject')->create(['type' => 'call']);
        Activity::factory()->for($this->teammate)->for($customers[1], 'subject')->create(['type' => 'note']);
        Activity::factory()->for($this->outsider)->for($customers[2], 'subject')->create(['type' => 'call']);
        $this->assertSame(2, Activity::visibleTo($this->me)->count());
        $this->assertSame(1, Activity::visibleTo($this->me)->where('type', 'call')->count());

        Contact::factory()->for($customers[0])->create(['is_primary' => true]);
        Contact::factory()->for($customers[1])->create(['is_primary' => false]);
        Contact::factory()->for($customers[2])->create(['is_primary' => true]);
        $this->assertSame(2, Contact::visibleTo($this->me)->count());
        $this->assertSame(1, Contact::visibleTo($this->me)->where('is_primary', true)->count());
    }

    public function test_the_team_column_is_qualified_so_the_scope_works_beside_a_join(): void
    {
        // customers has a team_id too: an unqualified one would be ambiguous.
        $mine = Customer::factory()->for($this->me)->create();
        $theirs = Customer::factory()->for($this->outsider)->create();
        Deal::factory()->for($this->me)->for($mine)->create();
        Deal::factory()->for($this->outsider)->for($theirs)->create();

        $count = Deal::query()
            ->join('customers', 'customers.id', '=', 'deals.customer_id')
            ->visibleTo($this->me)
            ->count();

        $grammar = Deal::query()->getQuery()->getGrammar();

        $this->assertSame(1, $count);
        $this->assertStringContainsString(
            $grammar->wrap('deals.team_id'),
            Deal::visibleTo($this->me)->toSql(),
        );
    }

    public function test_the_contact_scope_is_one_query_and_never_returns_another_teams_contacts(): void
    {
        $mine = Contact::factory()->for(Customer::factory()->for($this->me))->create();
        $teammates = Contact::factory()->for(Customer::factory()->for($this->teammate))->create();
        $outsiders = Contact::factory()->count(3)->for(Customer::factory()->for($this->outsider))->create();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $contacts = Contact::visibleTo($this->me)->get();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $queries, 'the customers should be a subquery, not a second query');
        $this->assertEqualsCanonicalizing([$mine->id, $teammates->id], $contacts->modelKeys());
        $this->assertSame([], array_values(array_intersect($contacts->modelKeys(), $outsiders->modelKeys())));
    }
}
