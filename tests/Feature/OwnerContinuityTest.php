<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Services\UserDeletionService;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/**
 * A team with members always keeps an owner. When a member deletes their
 * account and no remaining member is an owner, the successor (the oldest
 * remaining member) becomes one, judged on the rows as they are in the
 * database, never on the model the service was handed.
 */
class OwnerContinuityTest extends TestCase
{
    use RefreshDatabase;

    private const PAST = '2020-01-01 12:00:00';

    protected Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::factory()->create();
    }

    protected function member(string $createdAt, ?Team $team = null): User
    {
        return User::factory()->for($team ?? $this->team)->create(['created_at' => $createdAt]);
    }

    protected function owner(string $createdAt, ?Team $team = null): User
    {
        return User::factory()->owner()->for($team ?? $this->team)->create(['created_at' => $createdAt]);
    }

    /**
     * @return array<int, int>
     */
    protected function ownersOf(Team $team): array
    {
        return DB::table('users')
            ->where('team_id', $team->id)
            ->where('role', TeamRole::Owner->value)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function roleOf(User $user): ?string
    {
        return DB::table('users')->where('id', $user->id)->value('role');
    }

    protected function service(): UserDeletionService
    {
        return app(UserDeletionService::class);
    }

    /**
     * For the cases where the deletion must go through: an exception becomes
     * a failed assertion that says what was thrown.
     */
    protected function deleteWithoutException(User $user): void
    {
        try {
            $this->service()->delete($user);
        } catch (Throwable $e) {
            $this->fail('delete() threw: '.$e->getMessage());
        }
    }

    // ----------------------------------------------------- who becomes owner

    public function test_when_the_owner_leaves_the_oldest_remaining_member_becomes_owner(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $next = $this->member('2020-01-01 00:00:00');
        $this->member('2021-01-01 00:00:00');

        $this->service()->delete($owner);

        $this->assertModelMissing($owner);
        $this->assertSame([$next->id], $this->ownersOf($this->team));
    }

    public function test_a_member_leaving_a_team_with_an_owner_changes_no_roles(): void
    {
        // The oldest remaining member is not the owner, so a promotion would show.
        $owner = $this->owner('2021-01-01 00:00:00');
        $leaving = $this->member('2019-01-01 00:00:00');
        $other = $this->member('2020-01-01 00:00:00');

        $this->service()->delete($leaving);

        $this->assertSame([$owner->id], $this->ownersOf($this->team));
        $this->assertSame('member', $this->roleOf($other));
    }

    public function test_on_a_created_at_tie_the_lowest_id_is_promoted(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $first = $this->member('2020-01-01 00:00:00');
        $second = $this->member('2020-01-01 00:00:00');

        $this->service()->delete($owner);

        $this->assertLessThan($second->id, $first->id);
        $this->assertSame([$first->id], $this->ownersOf($this->team));
    }

    public function test_a_null_created_at_is_promoted_first(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $this->member('2018-01-01 00:00:00');
        $undated = $this->member('2020-01-01 00:00:00');
        DB::table('users')->where('id', $undated->id)->update(['created_at' => null]);

        $this->service()->delete($owner);

        $this->assertSame([$undated->id], $this->ownersOf($this->team));
    }

    public function test_an_owner_alone_leaves_with_their_team_and_another_team_is_untouched(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $otherTeam = Team::factory()->create();
        $otherOwner = $this->owner('2018-01-01 00:00:00', $otherTeam);
        $otherMember = $this->member('2017-01-01 00:00:00', $otherTeam);

        $this->service()->delete($owner);

        $this->assertModelMissing($owner);
        $this->assertModelMissing($this->team);
        $this->assertModelExists($otherTeam);
        $this->assertSame([$otherOwner->id], $this->ownersOf($otherTeam));
        $this->assertSame('member', $this->roleOf($otherMember));
    }

    public function test_a_team_without_an_owner_has_exactly_one_after_a_member_leaves(): void
    {
        $oldest = $this->member('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $this->member('2021-01-01 00:00:00');
        DB::table('users')->where('team_id', $this->team->id)->update(['role' => 'member']);

        $this->service()->delete($leaving);

        $this->assertSame([$oldest->id], $this->ownersOf($this->team));
    }

    // ------------------------------------------------------------ stale state

    public function test_a_stale_role_on_the_passed_in_model_is_ignored(): void
    {
        $leaving = $this->owner('2019-01-01 00:00:00');
        $successor = $this->member('2020-01-01 00:00:00');
        $newOwner = $this->member('2021-01-01 00:00:00');
        // Ownership moved after $leaving was loaded.
        DB::table('users')->where('id', $leaving->id)->update(['role' => 'member']);
        DB::table('users')->where('id', $newOwner->id)->update(['role' => 'owner']);

        $this->service()->delete($leaving);

        $this->assertSame([$newOwner->id], $this->ownersOf($this->team));
        $this->assertSame('member', $this->roleOf($successor));
    }

    public function test_a_stale_team_on_the_passed_in_model_is_ignored(): void
    {
        $teamA = $this->team;
        $teamB = Team::factory()->create();
        $stayer = $this->member('2019-01-01 00:00:00', $teamA);
        $leaving = $this->member('2020-01-01 00:00:00', $teamA);
        $ownerB = $this->owner('2018-01-01 00:00:00', $teamB);
        $customer = Customer::factory()->for($leaving)->create();
        $lead = Lead::factory()->for($leaving)->create();
        // Moved to team B after $leaving was loaded.
        DB::table('users')->where('id', $leaving->id)->update(['team_id' => $teamB->id]);

        $this->deleteWithoutException($leaving);

        $this->assertModelMissing($leaving);
        $this->assertModelExists($teamA);
        $this->assertSame('member', $this->roleOf($stayer));
        $this->assertSame([$ownerB->id], $this->ownersOf($teamB));
        $this->assertSame($ownerB->id, $customer->fresh()->user_id);
        $this->assertSame($ownerB->id, $lead->fresh()->user_id);
    }

    public function test_a_stale_team_does_not_send_the_alone_branch_to_the_old_team(): void
    {
        $teamA = $this->team;
        $teamB = Team::factory()->create();
        $stayer = $this->member('2019-01-01 00:00:00', $teamA);
        $leaving = $this->member('2020-01-01 00:00:00', $teamA);
        Customer::factory()->for($leaving)->create();
        // Moved, alone, to team B after $leaving was loaded.
        DB::table('users')->where('id', $leaving->id)->update(['team_id' => $teamB->id]);

        $this->deleteWithoutException($leaving);

        $this->assertModelMissing($leaving);
        $this->assertModelMissing($teamB);
        $this->assertModelExists($teamA);
        $this->assertModelExists($stayer);
    }

    public function test_model_listeners_see_the_users_current_team_and_role(): void
    {
        $teamA = $this->team;
        $teamB = Team::factory()->create();
        $this->member('2019-01-01 00:00:00', $teamA);
        $leaving = $this->member('2020-01-01 00:00:00', $teamA);
        $this->owner('2018-01-01 00:00:00', $teamB);
        // Moved to team B, and made an owner there, after $leaving was loaded.
        DB::table('users')->where('id', $leaving->id)->update(['team_id' => $teamB->id, 'role' => 'owner']);

        $seen = null;
        User::deleting(function (User $user) use (&$seen) {
            $seen = ['team_id' => $user->team_id, 'role' => $user->role];
        });

        $this->deleteWithoutException($leaving);

        $this->assertSame(['team_id' => $teamB->id, 'role' => TeamRole::Owner], $seen);
    }

    public function test_a_user_who_changes_team_mid_deletion_makes_it_fail_without_changes(): void
    {
        $teamB = Team::factory()->create();
        $leaving = $this->owner('2019-01-01 00:00:00');
        $successor = $this->member('2020-01-01 00:00:00');
        $ownerB = $this->owner('2018-01-01 00:00:00', $teamB);
        $customer = Customer::factory()->for($leaving)->create();

        // Right after the service reads the leaver's team, they are moved to
        // team B, as a concurrent change would. The flag stops the listener
        // reacting to anything after that, including its own update.
        $grammar = DB::connection()->getQueryGrammar();
        $freshRead = strtolower('select '.$grammar->wrap('team_id').' from '.$grammar->wrapTable('users'));
        $armed = true;
        DB::listen(function ($query) use (&$armed, $freshRead, $leaving, $teamB) {
            if ($armed && str_starts_with(strtolower($query->sql), $freshRead)) {
                $armed = false;
                DB::table('users')->where('id', $leaving->id)->update(['team_id' => $teamB->id]);
            }
        });

        try {
            $this->assertThrows(
                fn () => $this->service()->delete($leaving),
                RuntimeException::class,
                'The user changed team while being deleted.',
            );
        } finally {
            $armed = false;
        }

        $this->assertModelExists($leaving);
        $this->assertSame('owner', $this->roleOf($leaving));
        $this->assertSame('member', $this->roleOf($successor));
        $this->assertSame([$ownerB->id], $this->ownersOf($teamB));
        $this->assertSame($leaving->id, $customer->fresh()->user_id);
    }

    public function test_a_user_who_is_already_gone_is_left_as_they_are(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $leaving = $this->member('2020-01-01 00:00:00');
        $other = $this->member('2021-01-01 00:00:00');
        DB::table('users')->where('id', $leaving->id)->delete();

        $this->deleteWithoutException($leaving);

        $this->assertSame([$owner->id], $this->ownersOf($this->team));
        $this->assertSame('member', $this->roleOf($other));
        $this->assertSame(2, DB::table('users')->where('team_id', $this->team->id)->count());
    }

    // ------------------------------------------------- how the change is made

    public function test_the_promotion_leaves_the_successors_updated_at_alone(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $successor = $this->member('2020-01-01 00:00:00');
        DB::table('users')->where('id', $successor->id)->update(['updated_at' => self::PAST]);

        $this->service()->delete($owner);

        $this->assertSame('owner', $this->roleOf($successor));
        $this->assertSame(self::PAST, $successor->fresh()->updated_at->toDateTimeString());
    }

    public function test_deleting_locks_the_teams_members_and_nothing_else_inside_the_transaction(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $this->member('2020-01-01 00:00:00');

        // SQLite has no row locks and compiles lockForUpdate() to nothing, so
        // two concurrent deletions cannot be raced here. What can be checked
        // is which query requests the lock, and that it does so from inside
        // the transaction, which is what makes MySQL queue them.
        $connection = DB::connection();
        $baseLevel = $connection->transactionLevel();

        // The spy extends SQLiteGrammar because SQLite compiles the lock to
        // nothing, so compileLock() is the only place the request shows up. On
        // any other driver the grammar emits FOR UPDATE itself, and swapping in
        // an SQLite grammar would make the connection emit SQLite-quoted SQL,
        // so there the queries are read from a listener instead.
        if ($connection->getDriverName() === 'sqlite') {
            $original = $connection->getQueryGrammar();
            $spy = new class($connection) extends SQLiteGrammar
            {
                /** @var array<int, array{table: string, columns: array<int, string>, level: int}> */
                public array $locks = [];

                protected function compileLock(Builder $query, $value)
                {
                    $this->locks[] = [
                        'table' => $query->from,
                        'columns' => array_column($query->wheres, 'column'),
                        'level' => $this->connection->transactionLevel(),
                    ];

                    return parent::compileLock($query, $value);
                }
            };

            $connection->setQueryGrammar($spy);

            try {
                $this->service()->delete($owner);
            } finally {
                $connection->setQueryGrammar($original);
            }

            $userLocks = array_values(array_filter($spy->locks, fn (array $lock) => $lock['table'] === 'users'));

            $this->assertCount(1, $userLocks, 'expected exactly one locked query on users');
            $this->assertSame(['team_id'], $userLocks[0]['columns']);
            $this->assertGreaterThan($baseLevel, $userLocks[0]['level'], 'the lock was taken outside the transaction');
        } else {
            // A listener cannot be removed from the connection, so the flag
            // stops it recording once the deletion is done.
            $recording = true;
            $locked = [];
            $grammar = $connection->getQueryGrammar();
            $usersTable = $grammar->wrapTable('users');

            DB::listen(function ($query) use (&$recording, &$locked, $usersTable) {
                if ($recording
                    && str_starts_with(strtolower($query->sql), 'select')
                    && str_contains($query->sql, $usersTable)
                    && str_contains(strtolower($query->sql), 'for update')) {
                    $locked[] = ['sql' => $query->sql, 'level' => $query->connection->transactionLevel()];
                }
            });

            try {
                $this->service()->delete($owner);
            } finally {
                $recording = false;
            }

            $this->assertCount(1, $locked, 'expected exactly one locked query on users');
            $this->assertStringContainsString('where '.$grammar->wrap('team_id').' = ?', $locked[0]['sql']);
            $this->assertGreaterThan($baseLevel, $locked[0]['level'], 'the lock was taken outside the transaction');
        }

        $this->assertModelMissing($owner);
    }

    public function test_when_the_delete_fails_the_promotion_and_the_transfer_roll_back(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $successor = $this->member('2020-01-01 00:00:00');
        $customer = Customer::factory()->for($owner)->create();
        // Registered after the observer, so it runs once the guard has passed.
        User::deleting(fn () => throw new RuntimeException('delete failed'));

        $this->assertThrows(fn () => $this->service()->delete($owner), RuntimeException::class);

        $this->assertModelExists($owner);
        $this->assertSame('member', $this->roleOf($successor));
        $this->assertSame($owner->id, $customer->fresh()->user_id);
    }

    public function test_when_the_promotion_fails_the_transfer_and_the_delete_roll_back(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $successor = $this->member('2020-01-01 00:00:00');
        $customer = Customer::factory()->for($owner)->create();

        // A listener cannot be removed from the connection, so the flag stops
        // it throwing once the deletion is done.
        $grammar = DB::connection()->getQueryGrammar();
        $promotion = strtolower('update '.$grammar->wrapTable('users').' set '.$grammar->wrap('role'));
        $armed = true;
        DB::listen(function ($query) use (&$armed, $promotion) {
            if ($armed && str_starts_with(strtolower($query->sql), $promotion)) {
                throw new RuntimeException('promotion failed');
            }
        });

        try {
            $this->assertThrows(fn () => $this->service()->delete($owner), RuntimeException::class, 'promotion failed');
        } finally {
            $armed = false;
        }

        $this->assertModelExists($owner);
        $this->assertSame($owner->id, $customer->fresh()->user_id);
        $this->assertSame('member', $this->roleOf($successor));
    }

    // ------------------------------------------------------------- over HTTP

    public function test_an_owner_deleting_their_account_hands_ownership_to_the_oldest_teammate(): void
    {
        $owner = $this->owner('2019-01-01 00:00:00');
        $next = $this->member('2020-01-01 00:00:00');
        $this->member('2021-01-01 00:00:00');

        $this->actingAs($owner)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertModelMissing($owner);
        $this->assertSame([$next->id], $this->ownersOf($this->team));
    }
}
