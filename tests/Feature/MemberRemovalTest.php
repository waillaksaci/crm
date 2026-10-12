<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Services\MemberRemovalService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use LogicException;
use RuntimeException;
use Tests\TestCase;

/**
 * An owner removing a member. Through HTTP for the outcome, the denials and
 * the page; through the service for what a request cannot set up: a stale
 * actor, a member acting mid-removal, a failure part way, and the locks.
 */
class MemberRemovalTest extends TestCase
{
    use RefreshDatabase;

    private const PAST = '2020-01-01 12:00:00';

    protected Team $team;

    protected User $owner;

    protected User $target;

    protected User $teammate;

    protected User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
        $this->owner = User::factory()->owner()->for($this->team)->create(['name' => 'Olive Owner']);
        $this->target = User::factory()->for($this->team)->create(['name' => 'Tom Target']);
        $this->teammate = User::factory()->for($this->team)->create();
        $this->outsider = User::factory()->create();
    }

    protected function service(): MemberRemovalService
    {
        return app(MemberRemovalService::class);
    }

    protected function remove(User $as, User|string $member): TestResponse
    {
        // A literal path for raw ids: route() would refuse one the route's
        // pattern rejects.
        $path = $member instanceof User ? route('team.members.destroy', $member) : '/team/members/'.$member;

        return $this->actingAs($as)->delete($path);
    }

    /**
     * A customer, a lead, a deal on the customer and an activity on the deal,
     * all owned by the user and last updated in the past, as in
     * AccountDeletionTest.
     *
     * @return array{customer: Customer, lead: Lead, deal: Deal, activity: Activity}
     */
    protected function records(User $user): array
    {
        $stamp = ['updated_at' => self::PAST];

        $customer = Customer::factory()->for($user)->create($stamp);
        $lead = Lead::factory()->for($user)->create($stamp);
        $deal = Deal::factory()->for($user)->for($customer)->create($stamp + ['stage' => 'proposal']);
        $activity = Activity::factory()->for($user)->for($deal, 'subject')->create($stamp);

        return compact('customer', 'lead', 'deal', 'activity');
    }

    protected function invitation(User $creator, array $attributes = []): Invitation
    {
        return Invitation::factory()->for($creator->team)->create(
            ['created_by' => $creator->id, 'updated_at' => self::PAST] + $attributes,
        );
    }

    /**
     * Every row a removal could touch, so a before and after compare whole.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    protected function snapshot(): array
    {
        $rows = fn (string $table, array $columns) => DB::table($table)->orderBy('id')->get($columns)
            ->map(fn (object $row) => (array) $row)->all();

        $owned = ['id', 'user_id', 'team_id', 'updated_at'];

        return [
            'users' => $rows('users', ['id', 'team_id', 'role', 'updated_at']),
            'teams' => $rows('teams', ['id', 'name']),
            'customers' => $rows('customers', $owned),
            'leads' => $rows('leads', $owned),
            'deals' => $rows('deals', $owned),
            'activities' => $rows('activities', $owned),
            'invitations' => $rows('invitations', ['id', 'team_id', 'created_by', 'revoked_at', 'updated_at']),
        ];
    }

    protected function assertOwnedBy(User $user, Team $team, array $records, string $whose): void
    {
        foreach ($records as $kind => $record) {
            $row = DB::table($record->getTable())->where('id', $record->id)->first();
            $this->assertSame([$user->id, $team->id, self::PAST], [$row->user_id, $row->team_id, $row->updated_at], "{$whose} {$kind}");
        }
    }

    // ---------------------------------------------------------- outcome

    public function test_removing_a_member_hands_their_records_to_the_owner_and_gives_them_a_team_of_their_own(): void
    {
        $theirs = $this->records($this->target);
        $teammates = $this->records($this->teammate);
        $owners = $this->records($this->owner);

        $this->remove($this->owner, $this->target)
            ->assertRedirect(route('team.members.index'))
            ->assertSessionHas('success', 'Tom Target was removed from the team.');

        $removed = $this->target->fresh();
        $this->assertNotSame($this->team->id, $removed->team_id, 'the target is still on the team');
        $this->assertSame(TeamRole::Owner, $removed->role, 'the target does not own their new team');
        $this->assertSame(Team::nameFor('Tom Target'), $removed->team->name, 'the new team is not named for the target');
        $this->assertSame([$removed->id], User::query()->where('team_id', $removed->team_id)->pluck('id')->all(), 'the target is not alone on their new team');

        $this->assertOwnedBy($this->owner, $this->team, $theirs, "the target's");
        $this->assertOwnedBy($this->teammate, $this->team, $teammates, "the teammate's");
        $this->assertOwnedBy($this->owner, $this->team, $owners, "the owner's");
        $this->assertSame(TeamRole::Owner, $this->owner->fresh()->role);
    }

    public function test_only_the_targets_usable_invitations_are_revoked(): void
    {
        $pending = $this->invitation($this->target);
        $untouched = [
            'used' => $this->invitation($this->target, ['used_at' => self::PAST]),
            'expired' => $this->invitation($this->target, ['expires_at' => self::PAST]),
            'revoked' => $this->invitation($this->target, ['revoked_at' => self::PAST]),
            "a teammate's pending" => $this->invitation($this->teammate),
        ];
        $before = fn (Invitation $invitation) => (array) DB::table('invitations')->where('id', $invitation->id)->first();
        $rows = array_map($before, $untouched);

        $this->remove($this->owner, $this->target)->assertRedirect();

        $revoked = $pending->fresh();
        $this->assertNotNull($revoked->revoked_at, "the target's pending invitation was not revoked");
        $this->assertSame($this->target->id, $revoked->created_by, 'created_by was not kept');
        $this->assertFalse($revoked->isUsable());

        foreach ($untouched as $kind => $invitation) {
            $this->assertSame($rows[$kind], $before($invitation), "{$kind} invitation was changed");
        }
    }

    // ---------------------------------------------------------- denials

    public function test_each_denial_changes_nothing(): void
    {
        $this->records($this->target);
        $this->records($this->teammate);
        $this->invitation($this->target);

        $secondOwner = User::factory()->for($this->team)->create();
        DB::table('users')->where('id', $secondOwner->id)->update(['role' => 'owner']);
        $secondOwner = $secondOwner->fresh();

        $missing = (string) (User::query()->max('id') + 1000);

        $cases = [
            'a member removing a member' => [$this->teammate, $this->target, 403],
            'an owner removing themselves' => [$this->owner, $this->owner, 403],
            'an owner removing another owner' => [$this->owner, $secondOwner, 403],
            "an owner removing another team's user" => [$this->owner, $this->outsider, 404],
            'an owner removing a missing id' => [$this->owner, $missing, 404],
            'an owner removing a 20-digit id' => [$this->owner, str_repeat('9', 20), 404],
        ];

        foreach ($cases as $label => [$actor, $member, $status]) {
            $before = $this->snapshot();

            $this->assertSame($status, $this->remove($actor, $member)->status(), $label);
            $this->assertEquals($before, $this->snapshot(), "{$label} changed something");
        }
    }

    public function test_removing_the_same_member_twice_is_a_404_the_second_time(): void
    {
        $this->records($this->target);

        $this->remove($this->owner, $this->target)->assertRedirect(route('team.members.index'));
        $before = $this->snapshot();

        $this->assertSame(404, $this->remove($this->owner, $this->target)->status(), 'second removal');
        $this->assertEquals($before, $this->snapshot(), 'the second removal changed something');
    }

    public function test_extra_request_fields_are_ignored(): void
    {
        $this->actingAs($this->owner)->delete(route('team.members.destroy', $this->target), [
            'role' => 'member',
            'team_id' => $this->outsider->team_id,
        ])->assertRedirect(route('team.members.index'));

        $removed = $this->target->fresh();
        $this->assertNotContains($removed->team_id, [$this->team->id, $this->outsider->team_id]);
        $this->assertSame(TeamRole::Owner, $removed->role);
        $this->assertSame(TeamRole::Owner, $this->owner->fresh()->role);
        $this->assertSame($this->team->id, $this->owner->fresh()->team_id);
    }

    // ----------------------------------------------- stale models, races

    public function test_an_actor_demoted_since_they_were_loaded_is_refused(): void
    {
        $this->records($this->target);
        $stale = $this->owner->fresh();
        DB::table('users')->where('id', $this->owner->id)->update(['role' => 'member']);
        $before = $this->snapshot();

        $this->assertThrows(fn () => $this->service()->remove($stale, $this->target->id), AuthorizationException::class);

        $this->assertSame(TeamRole::Owner, $stale->role, 'the instance was meant to be stale');
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_an_actor_moved_to_another_team_since_they_were_loaded_finds_no_such_member(): void
    {
        $this->records($this->target);
        $stale = $this->owner->fresh();
        DB::table('users')->where('id', $this->owner->id)->update(['team_id' => $this->outsider->team_id]);
        $before = $this->snapshot();

        $this->assertThrows(fn () => $this->service()->remove($stale, $this->target->id), ModelNotFoundException::class);

        $this->assertSame($this->team->id, $stale->team_id, 'the instance was meant to be stale');
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_a_removed_member_acting_on_a_stale_model_cannot_write_to_the_old_team(): void
    {
        $owners = $this->records($this->owner);
        $stale = $this->target;

        $this->service()->remove($this->owner, $this->target->id);
        $newTeamId = $this->target->fresh()->team_id;
        $this->assertSame($this->team->id, $stale->team_id, 'the instance was meant to be stale');

        $customer = $stale->customers()->create(Customer::factory()->raw());
        $this->assertSame($newTeamId, $customer->fresh()->team_id, 'a customer made through the stale model landed on the old team');

        $this->assertThrows(
            fn () => Deal::factory()->for($stale)->for($owners['customer'])->create(),
            LogicException::class,
        );
        $this->assertThrows(
            fn () => Activity::factory()->for($stale)->for($owners['deal'], 'subject')->create(),
            LogicException::class,
        );
        $this->assertSame(0, Deal::query()->where('user_id', $stale->id)->count());
        $this->assertSame(0, Activity::query()->where('user_id', $stale->id)->count());
    }

    public function test_a_failure_part_way_rolls_everything_back(): void
    {
        $this->records($this->target);
        $this->invitation($this->target);
        // The last step: by now the records and invitations have been written.
        Team::creating(fn () => throw new RuntimeException('team creation failed'));
        $before = $this->snapshot();

        $this->assertThrows(fn () => $this->service()->remove($this->owner, $this->target->id), RuntimeException::class);

        $this->assertEquals($before, $this->snapshot(), 'a failed removal left changes behind');
    }

    public function test_removing_locks_the_teams_members_once_after_one_plain_read(): void
    {
        // SQLite has no row locks and compiles lockForUpdate() to nothing, so
        // what is checked is which query requests the lock, from inside the
        // transaction, and that only the team_id read comes before it. See
        // OwnerContinuityTest for why the two drivers are read differently.
        $connection = DB::connection();
        $baseLevel = $connection->transactionLevel();
        $grammar = $connection->getQueryGrammar();
        $teamRead = 'select '.$grammar->wrap('team_id').' from '.$grammar->wrapTable('users').' where '.$grammar->wrap('users.id').' = ?';

        // A listener cannot be removed from the connection, so the flag stops
        // it recording once the removal is done.
        $recording = true;
        $queries = [];
        $levels = [];
        DB::listen(function ($query) use (&$recording, &$queries, &$levels) {
            if ($recording) {
                $queries[] = $query->sql;
                $levels[] = $query->connection->transactionLevel();
            }
        });

        if ($connection->getDriverName() === 'sqlite') {
            $original = $connection->getQueryGrammar();
            $spy = new class($connection) extends SQLiteGrammar
            {
                /** @var array<int, array{table: string, columns: array<int, string>, level: int, after: int}> */
                public array $locks = [];

                /** @var \Closure(): int */
                public \Closure $executed;

                protected function compileLock(Builder $query, $value)
                {
                    $this->locks[] = [
                        'table' => $query->from,
                        'columns' => array_column($query->wheres, 'column'),
                        'level' => $this->connection->transactionLevel(),
                        'after' => ($this->executed)(),
                    ];

                    return parent::compileLock($query, $value);
                }
            };
            $spy->executed = function () use (&$queries) {
                return count($queries);
            };

            $connection->setQueryGrammar($spy);

            try {
                $this->service()->remove($this->owner, $this->target->id);
            } finally {
                $connection->setQueryGrammar($original);
                $recording = false;
            }

            $this->assertCount(1, $spy->locks, 'expected exactly one locking query');
            $this->assertSame('users', $spy->locks[0]['table']);
            $this->assertSame(['team_id'], $spy->locks[0]['columns']);
            $this->assertGreaterThan($baseLevel, $spy->locks[0]['level'], 'the lock was taken outside the transaction');
            $before = array_slice($queries, 0, $spy->locks[0]['after']);
        } else {
            try {
                $this->service()->remove($this->owner, $this->target->id);
            } finally {
                $recording = false;
            }

            $locking = array_keys(array_filter($queries, fn (string $sql) => str_contains(strtolower($sql), 'for update')));
            $this->assertCount(1, $locking, 'expected exactly one locking query');
            $lock = $queries[$locking[0]];
            $this->assertStringStartsWith('select * from '.$grammar->wrapTable('users'), $lock);
            $this->assertStringContainsString('where '.$grammar->wrap('team_id').' = ?', $lock);
            $this->assertGreaterThan($baseLevel, $levels[$locking[0]], 'the lock was taken outside the transaction');
            $before = array_slice($queries, 0, $locking[0]);
        }

        $this->assertCount(1, $before, 'expected only the team_id read before the lock');
        $this->assertStringStartsWith($teamRead, $before[0]);
        $this->assertNotSame($this->team->id, $this->target->fresh()->team_id);
    }

    // ------------------------------------------------------------- page

    public function test_afterwards_the_old_team_no_longer_lists_them_and_their_page_lists_only_them(): void
    {
        $this->remove($this->owner, $this->target)->assertRedirect();

        $this->actingAs($this->owner)->get(route('team.members.index'))
            ->assertOk()
            ->assertSee($this->owner->email)
            ->assertDontSee($this->target->email);

        $removed = $this->target->fresh();
        $page = $this->actingAs($removed)->get(route('team.members.index'))->assertOk();

        $this->assertSame([$removed->id], collect($page->viewData('members')->items())->pluck('id')->all());
        $page->assertSeeInOrder([$removed->email, 'Owner'])
            ->assertDontSee($this->owner->email)
            ->assertDontSee($this->teammate->email);
    }

    public function test_an_owner_sees_remove_for_members_only_and_a_member_sees_none(): void
    {
        $secondOwner = User::factory()->for($this->team)->create();
        DB::table('users')->where('id', $secondOwner->id)->update(['role' => 'owner']);

        $actions = function (User $as): array {
            $html = $this->actingAs($as)->get(route('team.members.index'))->assertOk()->getContent();
            preg_match_all('#<form method="POST" action="([^"]*/team/members/[^"]*)"#', $html, $m);
            sort($m[1]);

            return $m[1];
        };

        $expected = [route('team.members.destroy', $this->target), route('team.members.destroy', $this->teammate)];
        sort($expected);

        $this->assertSame($expected, $actions($this->owner), 'Remove forms an owner sees');
        $this->assertSame([], $actions($this->teammate), 'Remove forms a member sees');
    }

    public function test_a_quote_in_the_name_is_escaped_for_javascript_in_the_confirm(): void
    {
        $this->teammate->forceFill(['name' => "Mo O'Brien"])->save();

        $html = $this->actingAs($this->owner)->get(route('team.members.index'))->assertOk()->getContent();

        $action = preg_quote(route('team.members.destroy', $this->teammate), '#');
        $this->assertSame(1, preg_match('#<form method="POST" action="'.$action.'"[^>]*onsubmit="([^"]*)"#s', $html, $m), 'no Remove form for the member');

        // The quote as @js writes it: a JSON \u escape of code point 0027.
        $quote = '\\'.'u0027';
        $this->assertStringContainsString("confirm('Remove Mo O{$quote}Brien? Their customers", $m[1], 'the name is not escaped for JavaScript');
        $this->assertStringNotContainsString("O'Brien", $m[1]);
        $this->assertStringNotContainsString('O&#039;Brien', $m[1]);
    }
}
