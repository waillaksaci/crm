<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Customers are read through Customer::visibleTo(), so a teammate's customers
 * are listed and exported with the user's own. Writing is still decided by
 * CustomerPolicy, which compares user_id until the policies move to teams.
 */
class CustomerTeamVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected Team $team;

    protected User $me;

    protected User $teammate;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->me = User::factory()->for($this->team)->create();
        $this->teammate = User::factory()->for($this->team)->create();
        $this->outsider = User::factory()->create();
    }

    protected function customer(User $owner, string $name, array $attributes = []): Customer
    {
        return Customer::factory()->for($owner)->create(array_merge(['company_name' => $name, 'status' => 'active'], $attributes));
    }

    /** A customer nobody can reach: no email and no phone. */
    protected function unreachable(User $owner, string $name): Customer
    {
        return $this->customer($owner, $name, ['email' => null, 'phone' => null]);
    }

    /** @return array<int, string> */
    protected function indexNames(array $query = []): array
    {
        return $this->actingAs($this->me)
            ->get(route('customers.index', $query))
            ->viewData('customers')
            ->getCollection()
            ->pluck('company_name')
            ->all();
    }

    protected function export(array $query = []): string
    {
        return $this->actingAs($this->me)->get(route('customers.export', $query))->streamedContent();
    }

    // -------------------------------------------------------- index and export

    public function test_the_index_lists_a_teammates_customer_and_not_another_teams(): void
    {
        $this->customer($this->me, 'Mine Alpha');
        $this->customer($this->teammate, 'Teammate Bravo');
        $this->customer($this->outsider, 'Outsider Charlie');

        $this->assertEqualsCanonicalizing(['Mine Alpha', 'Teammate Bravo'], $this->indexNames());
    }

    public function test_the_export_includes_a_teammates_customer_and_not_another_teams(): void
    {
        $this->customer($this->me, 'Mine Alpha');
        $this->customer($this->teammate, 'Teammate Bravo');
        $this->customer($this->outsider, 'Outsider Charlie');

        $csv = $this->export();

        $this->assertStringContainsString('Mine Alpha', $csv);
        $this->assertStringContainsString('Teammate Bravo', $csv);
        $this->assertStringNotContainsString('Outsider Charlie', $csv);
    }

    public function test_the_same_holds_under_a_filter(): void
    {
        $this->unreachable($this->me, 'Mine Unreachable');
        $this->unreachable($this->teammate, 'Teammate Unreachable');
        $this->unreachable($this->outsider, 'Outsider Unreachable');
        $this->customer($this->teammate, 'Teammate Reachable');

        $this->assertEqualsCanonicalizing(
            ['Mine Unreachable', 'Teammate Unreachable'],
            $this->indexNames(['filter' => 'unreachable']),
        );

        $csv = $this->export(['filter' => 'unreachable']);
        $this->assertStringContainsString('Teammate Unreachable', $csv);
        $this->assertStringNotContainsString('Outsider Unreachable', $csv);
        $this->assertStringNotContainsString('Teammate Reachable', $csv);
    }

    public function test_customers_without_contacts_are_listed_team_wide(): void
    {
        $this->customer($this->me, 'Mine Bare');
        $this->customer($this->teammate, 'Teammate Bare');
        $this->customer($this->outsider, 'Outsider Bare');
        Contact::factory()->for($this->customer($this->teammate, 'Teammate Staffed'))->create();

        $this->assertEqualsCanonicalizing(
            ['Mine Bare', 'Teammate Bare'],
            $this->indexNames(['filter' => 'without_contacts']),
        );
    }

    // ------------------------------------------------ filters through contacts

    public function test_unreachable_contacts_finds_a_teammates_customer_and_never_another_teams(): void
    {
        $blank = ['email' => null, 'phone' => null];

        Contact::factory()->for($this->customer($this->me, 'Mine Blank'))->create($blank);
        Contact::factory()->for($this->customer($this->teammate, 'Teammate Blank'))->create($blank);
        Contact::factory()->for($this->customer($this->outsider, 'Outsider Blank'))->create($blank);
        Contact::factory()->for($this->customer($this->teammate, 'Teammate Reachable'))->create();

        $this->assertEqualsCanonicalizing(
            ['Mine Blank', 'Teammate Blank'],
            $this->indexNames(['filter' => 'unreachable_contacts']),
        );
    }

    public function test_duplicate_contacts_finds_a_teammates_customer_and_never_another_teams(): void
    {
        $email = ['email' => 'shared@example.test'];

        // Two of the user's own customers share an email, so each is a
        // duplicate of the other. A teammate's and an outsider's customer have
        // a contact with the same email too.
        Contact::factory()->for($this->customer($this->me, 'Mine One'))->create($email);
        Contact::factory()->for($this->customer($this->me, 'Mine Two'))->create($email);
        Contact::factory()->for($this->customer($this->teammate, 'Teammate Shared'))->create($email);
        Contact::factory()->for($this->customer($this->outsider, 'Outsider Shared'))->create($email);
        Contact::factory()->for($this->customer($this->me, 'Mine Distinct'))->create();

        $this->assertEqualsCanonicalizing(
            ['Mine One', 'Mine Two', 'Teammate Shared'],
            $this->indexNames(['filter' => 'duplicate_contacts']),
        );
    }

    public function test_duplicates_are_still_judged_against_the_users_own_contacts(): void
    {
        // CURRENT BEHAVIOR, changing when the duplicate check moves to teams.
        // Contact::duplicated() looks for the matching contact among the
        // customers of one user id, which is still the signed-in user's. Two
        // teammate contacts that duplicate only each other are therefore not
        // found, even though both customers are listed.
        $email = ['email' => 'teammates-only@example.test'];

        Contact::factory()->for($this->customer($this->teammate, 'Teammate One'))->create($email);
        Contact::factory()->for($this->customer($this->teammate, 'Teammate Two'))->create($email);

        $this->assertSame([], $this->indexNames(['filter' => 'duplicate_contacts']));
        $this->assertEqualsCanonicalizing(['Teammate One', 'Teammate Two'], $this->indexNames());
    }

    // ------------------------------------------------------------------- bulk

    public function test_bulk_delete_with_own_teammate_and_other_team_ids(): void
    {
        $mine = $this->customer($this->me, 'Mine');
        $teammates = $this->customer($this->teammate, 'Teammates');
        $others = $this->customer($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('customers.bulk'), ['action' => 'delete', 'ids' => [$mine->id, $teammates->id, $others->id]])
            ->assertRedirect();

        $this->assertModelMissing($mine);
        $this->assertModelExists($others);

        // CURRENT BEHAVIOR, changing in slice 4. A teammate's customer is now
        // in scope, so it is counted as skipped, but CustomerPolicy still
        // compares user_id and refuses it. Once the policy moves to teams this
        // customer is deleted and the assertions below flip.
        $this->assertModelExists($teammates);
        $this->assertSame(
            'Deleted 1 customer. 1 was skipped because you cannot delete them.',
            session('error'),
        );

        // The other team's id is in neither number: one deleted, one skipped.
        $this->assertStringNotContainsString('2 were skipped', session('error'));
    }

    public function test_another_teams_id_is_indistinguishable_from_one_that_does_not_exist(): void
    {
        $first = $this->customer($this->me, 'First');
        $second = $this->customer($this->me, 'Second');
        $others = $this->customer($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('customers.bulk'), ['action' => 'delete', 'ids' => [$first->id, $others->id]]);
        $withOtherTeam = [session('success'), session('error')];

        $this->actingAs($this->me)
            ->post(route('customers.bulk'), ['action' => 'delete', 'ids' => [$second->id, 999999]]);
        $withMissing = [session('success'), session('error')];

        $this->assertSame($withMissing, $withOtherTeam);
        $this->assertSame('Deleted 1 customer.', $withOtherTeam[0]);
        $this->assertModelExists($others);
    }

    public function test_a_bulk_status_change_leaves_another_teams_customer_alone(): void
    {
        $mine = $this->customer($this->me, 'Mine');
        $others = $this->customer($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('customers.bulk'), ['action' => 'deactivate', 'ids' => [$mine->id, $others->id]]);

        $this->assertSame('inactive', $mine->fresh()->status->value);
        $this->assertSame('active', $others->fresh()->status->value);
        $this->assertSame('Updated 1 customer.', session('success'));
    }

    public function test_the_policy_is_handed_customers_that_carry_their_team_id(): void
    {
        // The bulk select is partial, and the policy runs on those partial
        // models. CustomerPolicy does not read team_id yet, so nothing visible
        // depends on it today; this pins the column the team policy will need,
        // and fails if it is dropped from the select.
        $seen = [];
        Gate::before(function ($user, $ability, $arguments) use (&$seen) {
            foreach ($arguments as $argument) {
                if ($argument instanceof Customer) {
                    $seen[] = $argument;
                }
            }
        });

        $mine = $this->customer($this->me, 'Mine');
        $teammates = $this->customer($this->teammate, 'Teammates');

        $this->actingAs($this->me)
            ->post(route('customers.bulk'), ['action' => 'delete', 'ids' => [$mine->id, $teammates->id]]);

        $this->assertCount(2, $seen, 'the policy was not consulted for both customers');

        foreach ($seen as $customer) {
            $this->assertSame($this->team->id, $customer->team_id, 'the policy saw a customer without its team_id');
        }
    }
}
