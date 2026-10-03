<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Deals are read through Deal::visibleTo(), so a teammate's deals are listed,
 * exported and drawn on the pipeline board with the user's own. Writing is
 * still decided by DealPolicy, which compares user_id until the policies move
 * to teams. A deal's customer must still belong to the deal's user, so every
 * deal here is made with a customer of its owner's.
 */
class DealTeamVisibilityTest extends TestCase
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

    protected function deal(User $owner, string $title, array $attributes = []): Deal
    {
        return Deal::factory()
            ->for($owner)
            ->for(Customer::factory()->for($owner))
            ->create(array_merge(['title' => $title, 'stage' => 'proposal', 'value' => 100], $attributes));
    }

    /** @return array<int, string> */
    protected function indexTitles(array $query = []): array
    {
        return $this->actingAs($this->me)
            ->get(route('deals.index', $query))
            ->viewData('deals')
            ->getCollection()
            ->pluck('title')
            ->all();
    }

    protected function export(array $query = []): string
    {
        return $this->actingAs($this->me)->get(route('deals.export', $query))->streamedContent();
    }

    // ------------------------------------------- index, board and export

    public function test_the_index_lists_a_teammates_deal_and_not_another_teams(): void
    {
        $this->deal($this->me, 'Mine Alpha');
        $this->deal($this->teammate, 'Teammate Bravo');
        $this->deal($this->outsider, 'Outsider Charlie');

        $this->assertEqualsCanonicalizing(['Mine Alpha', 'Teammate Bravo'], $this->indexTitles());
    }

    public function test_the_export_includes_a_teammates_deal_and_not_another_teams(): void
    {
        $this->deal($this->me, 'Mine Alpha');
        $this->deal($this->teammate, 'Teammate Bravo');
        $this->deal($this->outsider, 'Outsider Charlie');

        $csv = $this->export();

        $this->assertStringContainsString('Mine Alpha', $csv);
        $this->assertStringContainsString('Teammate Bravo', $csv);
        $this->assertStringNotContainsString('Outsider Charlie', $csv);
    }

    public function test_the_pipeline_board_includes_a_teammates_deal_in_its_stage_totals(): void
    {
        $this->deal($this->me, 'Mine Proposal', ['stage' => 'proposal', 'value' => 100]);
        $this->deal($this->teammate, 'Teammate Proposal', ['stage' => 'proposal', 'value' => 250]);
        $this->deal($this->teammate, 'Teammate Negotiation', ['stage' => 'negotiation', 'value' => 40]);
        $this->deal($this->outsider, 'Outsider Proposal', ['stage' => 'proposal', 'value' => 999]);
        $this->deal($this->outsider, 'Outsider Won', ['stage' => 'won', 'value' => 5000]);

        $board = $this->actingAs($this->me)->get(route('deals.pipeline'))->viewData('board');

        $this->assertSame(2, $board['proposal']['count']);
        $this->assertEquals(350, $board['proposal']['total']);
        $this->assertEqualsCanonicalizing(
            ['Mine Proposal', 'Teammate Proposal'],
            $board['proposal']['deals']->pluck('title')->all(),
        );

        $this->assertSame(1, $board['negotiation']['count']);
        $this->assertEquals(40, $board['negotiation']['total']);

        // Nothing of the other team's, in any column.
        $this->assertSame(0, $board['won']['count']);
        $this->assertEquals(0, $board['won']['total']);
        $this->assertSame(3, collect($board)->sum('count'));
    }

    public function test_the_same_holds_under_a_stage_filter(): void
    {
        $this->deal($this->me, 'Mine Proposal', ['stage' => 'proposal']);
        $this->deal($this->teammate, 'Teammate Proposal', ['stage' => 'proposal']);
        $this->deal($this->outsider, 'Outsider Proposal', ['stage' => 'proposal']);
        $this->deal($this->teammate, 'Teammate Prospecting', ['stage' => 'prospecting']);
        $this->deal($this->outsider, 'Outsider Prospecting', ['stage' => 'prospecting']);

        $this->assertEqualsCanonicalizing(
            ['Mine Proposal', 'Teammate Proposal'],
            $this->indexTitles(['stage' => 'proposal']),
        );

        $csv = $this->export(['stage' => 'proposal']);
        $this->assertStringContainsString('Mine Proposal', $csv);
        $this->assertStringContainsString('Teammate Proposal', $csv);
        $this->assertStringNotContainsString('Outsider Proposal', $csv);
        $this->assertStringNotContainsString('Teammate Prospecting', $csv);
        $this->assertStringNotContainsString('Outsider Prospecting', $csv);
    }

    public function test_filtering_by_another_teams_customer_finds_nothing(): void
    {
        $theirs = $this->deal($this->outsider, 'Outsider Deal');
        $teammates = $this->deal($this->teammate, 'Teammate Deal');

        $this->assertSame([], $this->indexTitles(['customer' => $theirs->customer_id]));
        $this->assertSame(['Teammate Deal'], $this->indexTitles(['customer' => $teammates->customer_id]));
    }

    public function test_the_filter_dropdown_offers_the_teams_customers_and_not_another_teams(): void
    {
        // Customers with no deals at all, so only the dropdown's own query can
        // be what puts them on the page.
        Customer::factory()->for($this->me)->create(['company_name' => 'Mine Co']);
        Customer::factory()->for($this->teammate)->create(['company_name' => 'Teammate Co']);
        Customer::factory()->for($this->outsider)->create(['company_name' => 'Outsider Co']);

        $offered = $this->actingAs($this->me)
            ->get(route('deals.index'))
            ->viewData('customers')
            ->pluck('company_name')
            ->all();

        $this->assertEqualsCanonicalizing(['Mine Co', 'Teammate Co'], $offered);
    }

    // ------------------------------------------------------------------- bulk

    public function test_bulk_delete_with_own_teammate_and_other_team_ids(): void
    {
        $mine = $this->deal($this->me, 'Mine');
        $teammates = $this->deal($this->teammate, 'Teammates');
        $others = $this->deal($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('deals.bulk'), ['action' => 'delete', 'ids' => [$mine->id, $teammates->id, $others->id]])
            ->assertRedirect();

        $this->assertModelMissing($mine);
        $this->assertModelExists($others);

        // CURRENT BEHAVIOR, changing in slice 4. A teammate's deal is now in
        // scope, so it is counted as skipped, but DealPolicy still compares
        // user_id and refuses it. Once the policy moves to teams this deal is
        // deleted and the assertions below flip.
        $this->assertModelExists($teammates);
        $this->assertSame(
            'Deleted 1 deal. 1 was skipped because you cannot delete them.',
            session('error'),
        );

        // The other team's id is in neither number: one deleted, one skipped.
        $this->assertStringNotContainsString('2 were skipped', session('error'));
    }

    public function test_bulk_stage_change_with_own_teammate_and_other_team_ids(): void
    {
        $mine = $this->deal($this->me, 'Mine');
        $teammates = $this->deal($this->teammate, 'Teammates');
        $others = $this->deal($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('deals.bulk'), [
                'action' => 'stage',
                'stage' => 'negotiation',
                'ids' => [$mine->id, $teammates->id, $others->id],
            ])
            ->assertRedirect();

        $this->assertSame('negotiation', $mine->fresh()->stage->value);
        $this->assertNotNull($mine->fresh()->stage_changed_at);
        $this->assertSame('proposal', $others->fresh()->stage->value);

        // CURRENT BEHAVIOR, changing in slice 4. The teammate's deal is in
        // scope, so it is counted as skipped, but DealPolicy::changeStage still
        // compares user_id and refuses it, leaving it where it was. The reason
        // in the message ("already closed") is the stock one for this action and
        // is wrong here; the policy slice has to deal with that too.
        $this->assertSame('proposal', $teammates->fresh()->stage->value);
        $this->assertSame(
            'Updated 1 deal. 1 was skipped because they are already closed.',
            session('error'),
        );
        $this->assertStringNotContainsString('2 were skipped', session('error'));
    }

    public function test_another_teams_id_is_indistinguishable_from_one_that_does_not_exist_on_delete(): void
    {
        $first = $this->deal($this->me, 'First');
        $second = $this->deal($this->me, 'Second');
        $others = $this->deal($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('deals.bulk'), ['action' => 'delete', 'ids' => [$first->id, $others->id]]);
        $withOtherTeam = [session('success'), session('error')];

        $this->actingAs($this->me)
            ->post(route('deals.bulk'), ['action' => 'delete', 'ids' => [$second->id, 999999]]);
        $withMissing = [session('success'), session('error')];

        $this->assertSame($withMissing, $withOtherTeam);
        $this->assertSame('Deleted 1 deal.', $withOtherTeam[0]);
        $this->assertModelExists($others);
    }

    public function test_another_teams_id_is_indistinguishable_from_one_that_does_not_exist_on_stage_change(): void
    {
        $first = $this->deal($this->me, 'First');
        $second = $this->deal($this->me, 'Second');
        $others = $this->deal($this->outsider, 'Others');
        $payload = ['action' => 'stage', 'stage' => 'negotiation'];

        $this->actingAs($this->me)->post(route('deals.bulk'), $payload + ['ids' => [$first->id, $others->id]]);
        $withOtherTeam = [session('success'), session('error')];

        $this->actingAs($this->me)->post(route('deals.bulk'), $payload + ['ids' => [$second->id, 999999]]);
        $withMissing = [session('success'), session('error')];

        $this->assertSame($withMissing, $withOtherTeam);
        $this->assertSame('Updated 1 deal.', $withOtherTeam[0]);
        $this->assertSame('proposal', $others->fresh()->stage->value);
    }

    public function test_the_policy_is_handed_deals_that_carry_their_team_id(): void
    {
        // The bulk select is partial, and the policy runs on those partial
        // models. DealPolicy does not read team_id yet, so nothing visible
        // depends on it today; this pins the column the team policy will need,
        // and fails if it is dropped from the select. Both bulk actions share
        // the select but ask different abilities (delete, changeStage).
        $seen = [];
        Gate::before(function ($user, $ability, $arguments) use (&$seen) {
            foreach ($arguments as $argument) {
                if ($argument instanceof Deal) {
                    $seen[$ability][] = $argument;
                }
            }
        });

        foreach ([['delete', []], ['stage', ['stage' => 'negotiation']]] as [$action, $extra]) {
            $mine = $this->deal($this->me, "Mine {$action}");
            $teammates = $this->deal($this->teammate, "Teammates {$action}");

            $this->actingAs($this->me)
                ->post(route('deals.bulk'), ['action' => $action, 'ids' => [$mine->id, $teammates->id]] + $extra);
        }

        $this->assertSame(['delete', 'changeStage'], array_keys($seen));

        foreach ($seen as $ability => $deals) {
            $this->assertCount(2, $deals, "the policy was not consulted for both deals ({$ability})");

            foreach ($deals as $deal) {
                $this->assertSame($this->team->id, $deal->team_id, "the policy saw a deal without its team_id ({$ability})");
            }
        }
    }
}
