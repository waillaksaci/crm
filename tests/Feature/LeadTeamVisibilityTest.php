<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Leads are read through Lead::visibleTo(), so a teammate's leads are listed
 * and exported with the user's own. Writing is decided by LeadPolicy, which
 * compares teams, so a teammate may act on those leads too.
 */
class LeadTeamVisibilityTest extends TestCase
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

    protected function lead(User $owner, string $name, array $attributes = []): Lead
    {
        return Lead::factory()->for($owner)->create(array_merge(['name' => $name, 'status' => 'new'], $attributes));
    }

    /** @return array<int, string> */
    protected function indexNames(array $query = []): array
    {
        return $this->actingAs($this->me)
            ->get(route('leads.index', $query))
            ->viewData('leads')
            ->getCollection()
            ->pluck('name')
            ->all();
    }

    protected function export(array $query = []): string
    {
        return $this->actingAs($this->me)->get(route('leads.export', $query))->streamedContent();
    }

    // -------------------------------------------------------- index and export

    public function test_the_index_lists_a_teammates_lead_and_not_another_teams(): void
    {
        $this->lead($this->me, 'Mine Alpha');
        $this->lead($this->teammate, 'Teammate Bravo');
        $this->lead($this->outsider, 'Outsider Charlie');

        $names = $this->indexNames();

        $this->assertEqualsCanonicalizing(['Mine Alpha', 'Teammate Bravo'], $names);
    }

    public function test_the_export_includes_a_teammates_lead_and_not_another_teams(): void
    {
        $this->lead($this->me, 'Mine Alpha');
        $this->lead($this->teammate, 'Teammate Bravo');
        $this->lead($this->outsider, 'Outsider Charlie');

        $csv = $this->export();

        $this->assertStringContainsString('Mine Alpha', $csv);
        $this->assertStringContainsString('Teammate Bravo', $csv);
        $this->assertStringNotContainsString('Outsider Charlie', $csv);
    }

    public function test_the_same_holds_under_a_status_filter(): void
    {
        $this->lead($this->me, 'Mine New');
        $this->lead($this->teammate, 'Teammate New');
        $this->lead($this->outsider, 'Outsider New');
        $this->lead($this->teammate, 'Teammate Qualified', ['status' => 'qualified']);
        $this->lead($this->outsider, 'Outsider Qualified', ['status' => 'qualified']);

        $this->assertEqualsCanonicalizing(['Mine New', 'Teammate New'], $this->indexNames(['status' => 'new']));
        $this->assertEqualsCanonicalizing(['Teammate Qualified'], $this->indexNames(['status' => 'qualified']));

        $csv = $this->export(['status' => 'new']);
        $this->assertStringContainsString('Mine New', $csv);
        $this->assertStringContainsString('Teammate New', $csv);
        $this->assertStringNotContainsString('Outsider New', $csv);
        $this->assertStringNotContainsString('Teammate Qualified', $csv);
        $this->assertStringNotContainsString('Outsider Qualified', $csv);
    }

    public function test_the_same_holds_under_the_neglected_filter(): void
    {
        $old = now()->subDays(20);

        $this->lead($this->me, 'Mine Neglected', ['created_at' => $old]);
        $this->lead($this->teammate, 'Teammate Neglected', ['created_at' => $old]);
        $this->lead($this->outsider, 'Outsider Neglected', ['created_at' => $old]);
        $this->lead($this->teammate, 'Teammate Fresh');

        $this->assertEqualsCanonicalizing(
            ['Mine Neglected', 'Teammate Neglected'],
            $this->indexNames(['filter' => 'neglected']),
        );

        $csv = $this->export(['filter' => 'neglected']);
        $this->assertStringContainsString('Teammate Neglected', $csv);
        $this->assertStringNotContainsString('Outsider Neglected', $csv);
        $this->assertStringNotContainsString('Teammate Fresh', $csv);
    }

    // ------------------------------------------------------------------- bulk

    public function test_bulk_delete_with_own_teammate_and_other_team_ids(): void
    {
        $mine = $this->lead($this->me, 'Mine');
        $teammates = $this->lead($this->teammate, 'Teammates');
        $others = $this->lead($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('leads.bulk'), ['action' => 'delete', 'ids' => [$mine->id, $teammates->id, $others->id]])
            ->assertRedirect();

        // The user's lead and the teammate's lead are both deleted: LeadPolicy
        // compares teams, so a teammate's lead is as deletable as one's own.
        $this->assertModelMissing($mine);
        $this->assertModelMissing($teammates);
        $this->assertModelExists($others);

        // The other team's id is in neither number: two deleted, not three, and
        // nothing skipped.
        $this->assertSame('Deleted 2 leads.', session('success'));
        $this->assertNull(session('error'));
    }

    public function test_another_teams_id_is_indistinguishable_from_one_that_does_not_exist(): void
    {
        $first = $this->lead($this->me, 'First');
        $second = $this->lead($this->me, 'Second');
        $others = $this->lead($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('leads.bulk'), ['action' => 'delete', 'ids' => [$first->id, $others->id]]);
        $withOtherTeam = [session('success'), session('error')];

        $this->actingAs($this->me)
            ->post(route('leads.bulk'), ['action' => 'delete', 'ids' => [$second->id, 999999]]);
        $withMissing = [session('success'), session('error')];

        $this->assertSame($withMissing, $withOtherTeam);
        $this->assertSame('Deleted 1 lead.', $withOtherTeam[0]);
        $this->assertModelExists($others);
    }

    public function test_a_bulk_status_change_leaves_another_teams_lead_alone(): void
    {
        $mine = $this->lead($this->me, 'Mine');
        $others = $this->lead($this->outsider, 'Others');

        $this->actingAs($this->me)
            ->post(route('leads.bulk'), ['action' => 'contacted', 'ids' => [$mine->id, $others->id]]);

        $this->assertSame('contacted', $mine->fresh()->status->value);
        $this->assertSame('new', $others->fresh()->status->value);
        $this->assertSame('Updated 1 lead.', session('success'));
    }

    public function test_the_policy_is_handed_leads_that_carry_their_team_id(): void
    {
        // The bulk select is partial, and the policy runs on those partial
        // models. LeadPolicy compares team_id, so a lead selected without it
        // reads as null there and is refused; this pins the column and fails
        // if it is dropped from the select.
        $seen = [];
        Gate::before(function ($user, $ability, $arguments) use (&$seen) {
            foreach ($arguments as $argument) {
                if ($argument instanceof Lead) {
                    $seen[] = $argument;
                }
            }
        });

        $mine = $this->lead($this->me, 'Mine');
        $teammates = $this->lead($this->teammate, 'Teammates');

        $this->actingAs($this->me)
            ->post(route('leads.bulk'), ['action' => 'delete', 'ids' => [$mine->id, $teammates->id]]);

        $this->assertCount(2, $seen, 'the policy was not consulted for both leads');

        foreach ($seen as $lead) {
            $this->assertSame($this->team->id, $lead->team_id, 'the policy saw a lead without its team_id');
        }
    }
}
