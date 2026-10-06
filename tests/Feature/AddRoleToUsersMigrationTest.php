<?php

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/**
 * DatabaseMigrations rather than RefreshDatabase: the failed-backfill test
 * needs the migration's own transaction to really roll back, which it cannot
 * do inside the one RefreshDatabase wraps around each test. Fixtures are raw
 * inserts, so nothing here depends on the User model, and every test leaves
 * the column in place for the rollback that runs after it.
 */
class AddRoleToUsersMigrationTest extends TestCase
{
    use DatabaseMigrations;

    protected function migration(): Migration
    {
        return require database_path('migrations/2026_10_05_120000_add_role_to_users_table.php');
    }

    protected function team(string $name): int
    {
        return DB::table('teams')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function user(int $teamId, string $email, ?string $createdAt): int
    {
        return DB::table('users')->insertGetId([
            'team_id' => $teamId, 'name' => $email, 'email' => $email, 'password' => 'x',
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }

    /**
     * @return array<int, int>
     */
    protected function ownersOf(int $teamId): array
    {
        return DB::table('users')
            ->where('team_id', $teamId)
            ->where('role', 'owner')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function usersSnapshot(): array
    {
        return DB::table('users')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    /**
     * Team and user rows in batches of 100, one user per team.
     *
     * @return array<int, int> the team ids
     */
    protected function singleUserTeams(int $count): array
    {
        $now = now();

        foreach (array_chunk(range(1, $count), 100) as $batch) {
            DB::table('teams')->insert(array_map(fn (int $i) => [
                'name' => "Team {$i}", 'created_at' => $now, 'updated_at' => $now,
            ], $batch));
        }

        $teamIds = DB::table('teams')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $rows = array_map(fn (int $teamId) => [
            'team_id' => $teamId, 'name' => "User {$teamId}", 'email' => "user{$teamId}@example.com",
            'password' => 'x', 'created_at' => $now, 'updated_at' => $now,
        ], $teamIds);

        foreach (array_chunk($rows, 100) as $batch) {
            DB::table('users')->insert($batch);
        }

        return $teamIds;
    }

    // ------------------------------------------------------ who becomes owner

    public function test_the_oldest_user_owns_the_team_even_with_the_highest_id(): void
    {
        $migration = $this->migration();
        $migration->down();

        $first = $this->team('First');
        $this->user($first, 'young1@example.com', '2026-03-01 00:00:00');
        $firstOldest = $this->user($first, 'old1@example.com', '2026-01-01 00:00:00');

        $second = $this->team('Second');
        $this->user($second, 'young2@example.com', '2026-05-01 00:00:00');
        $this->user($second, 'middle2@example.com', '2026-04-01 00:00:00');
        $secondOldest = $this->user($second, 'old2@example.com', '2026-02-01 00:00:00');

        $migration->up();

        $this->assertSame([$firstOldest], $this->ownersOf($first));
        $this->assertSame([$secondOldest], $this->ownersOf($second));
    }

    public function test_on_a_created_at_tie_the_lowest_id_wins(): void
    {
        $migration = $this->migration();
        $migration->down();

        $team = $this->team('Tied');
        $lowest = $this->user($team, 'a@example.com', '2026-01-01 00:00:00');
        $this->user($team, 'b@example.com', '2026-01-01 00:00:00');
        $this->user($team, 'c@example.com', '2026-01-01 00:00:00');

        $migration->up();

        $this->assertSame([$lowest], $this->ownersOf($team));
    }

    public function test_a_null_created_at_sorts_first(): void
    {
        $migration = $this->migration();
        $migration->down();

        $one = $this->team('One null');
        $this->user($one, 'dated1@example.com', '2026-01-01 00:00:00');
        $undated = $this->user($one, 'null1@example.com', null);

        $two = $this->team('Two nulls');
        $this->user($two, 'dated2@example.com', '2026-01-01 00:00:00');
        $firstUndated = $this->user($two, 'null2a@example.com', null);
        $this->user($two, 'null2b@example.com', null);

        $migration->up();

        $this->assertSame([$undated], $this->ownersOf($one));
        $this->assertSame([$firstUndated], $this->ownersOf($two));
    }

    public function test_a_single_user_team_gets_an_owner(): void
    {
        $migration = $this->migration();
        $migration->down();

        $team = $this->team('Solo');
        $only = $this->user($team, 'only@example.com', '2026-01-01 00:00:00');

        $migration->up();

        $this->assertSame([$only], $this->ownersOf($team));
    }

    public function test_every_team_in_a_mixed_fixture_ends_with_exactly_one_owner(): void
    {
        $migration = $this->migration();
        $migration->down();

        $teams = [];
        foreach ([1, 2, 3, 4] as $size) {
            $teams[] = $team = $this->team("Size {$size}");

            for ($i = 1; $i <= $size; $i++) {
                // A mix of dates, ties and NULLs.
                $createdAt = match ($i % 3) {
                    0 => null,
                    1 => '2026-02-01 00:00:00',
                    2 => '2026-01-0'.$i.' 00:00:00',
                };
                $this->user($team, "t{$team}u{$i}@example.com", $createdAt);
            }
        }

        $migration->up();

        foreach ($teams as $team) {
            $this->assertCount(1, $this->ownersOf($team), "team {$team} does not have exactly one owner");
        }
        $this->assertSame(count($teams), DB::table('users')->where('role', 'owner')->count());
    }

    public function test_it_reaches_every_team_across_several_chunks(): void
    {
        $migration = $this->migration();
        $migration->down();

        $this->singleUserTeams(1100);

        $migration->up();

        $this->assertSame(1100, DB::table('users')->where('role', 'owner')->count());
        $this->assertSame(0, DB::table('users')->where('role', '!=', 'owner')->count());
    }

    // ---------------------------------------------------- running it again

    public function test_running_it_a_second_time_throws_nothing_and_changes_nothing(): void
    {
        $migration = $this->migration();
        $migration->down();

        $team = $this->team('Again');
        $this->user($team, 'old@example.com', '2026-01-01 00:00:00');
        $this->user($team, 'young@example.com', '2026-02-01 00:00:00');
        $this->user($this->team('Other'), 'other@example.com', null);

        $migration->up();
        $before = $this->usersSnapshot();

        try {
            $migration->up();
        } catch (Throwable $e) {
            $this->fail('a second up() threw: '.$e->getMessage());
        }

        $this->assertSame($before, $this->usersSnapshot());
    }

    public function test_down_then_up_drops_and_restores_the_column_and_derives_owners_again(): void
    {
        $migration = $this->migration();
        $migration->down();

        $team = $this->team('Round trip');
        $oldest = $this->user($team, 'old@example.com', '2026-01-01 00:00:00');
        $youngest = $this->user($team, 'young@example.com', '2026-02-01 00:00:00');
        $migration->up();

        // Ownership moved away from the oldest, so a re-derivation shows.
        DB::table('users')->where('id', $oldest)->update(['role' => 'member']);
        DB::table('users')->where('id', $youngest)->update(['role' => 'owner']);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'role'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('users', 'role'));
        $this->assertSame([$oldest], $this->ownersOf($team));
    }

    public function test_it_never_rebuilds_the_users_table(): void
    {
        $migration = $this->migration();
        $this->user($this->team('Watched'), 'watched@example.com', '2026-01-01 00:00:00');

        // A listener cannot be removed from the connection, so the flag stops
        // it recording once the migration is done.
        $recording = true;
        $statements = [];
        DB::listen(function ($query) use (&$recording, &$statements) {
            if ($recording) {
                $statements[] = strtolower($query->sql);
            }
        });

        try {
            $migration->down();
            $migration->up();
        } finally {
            $recording = false;
        }

        $this->assertNotEmpty(
            array_filter($statements, fn (string $sql) => str_contains($sql, 'alter table')),
            'no ALTER TABLE was captured',
        );

        foreach ($statements as $sql) {
            foreach (['create table', 'drop table', 'rename'] as $rebuild) {
                $this->assertStringNotContainsString($rebuild, $sql);
            }
        }
    }

    public function test_it_changes_no_other_column_on_any_row(): void
    {
        $migration = $this->migration();
        $migration->down();

        $team = $this->team('Untouched');
        $this->user($team, 'old@example.com', '2026-01-01 00:00:00');
        $this->user($team, 'undated@example.com', null);
        $verified = $this->user($this->team('Verified'), 'verified@example.com', '2026-03-01 00:00:00');
        DB::table('users')->where('id', $verified)->update([
            'email_verified_at' => '2026-03-02 00:00:00', 'remember_token' => 'remember-me',
        ]);

        $before = $this->usersSnapshot();

        $migration->up();

        $after = array_map(function (array $row) {
            unset($row['role']);

            return $row;
        }, $this->usersSnapshot());

        $this->assertSame($before, $after);
    }

    public function test_the_column_is_a_non_null_string_defaulting_to_member(): void
    {
        $column = collect(Schema::getColumns('users'))->firstWhere('name', 'role');

        $this->assertNotNull($column, 'users.role does not exist');
        $this->assertFalse($column['nullable']);
        $this->assertSame('varchar', strtolower($column['type_name']));
        $this->assertStringContainsString('member', (string) $column['default']);
    }

    // ----------------------------------------------------- partial failure

    public function test_a_failed_backfill_leaves_no_owners_behind(): void
    {
        $migration = $this->migration();

        // 501 teams make two chunks: the first is written, the second fails.
        $this->singleUserTeams(501);
        DB::table('users')->update(['role' => 'member']);

        $updateUsers = 'update '.strtolower(DB::connection()->getQueryGrammar()->wrapTable('users'));
        $armed = true;
        $updates = 0;
        DB::listen(function ($query) use (&$armed, &$updates, $updateUsers) {
            if ($armed && str_starts_with(strtolower($query->sql), $updateUsers) && ++$updates === 2) {
                throw new RuntimeException('the second chunk failed');
            }
        });

        // fail() is kept out of the try: PHPUnit's assertion errors are
        // RuntimeExceptions too, and the catch would swallow it.
        $thrown = null;

        try {
            $migration->up();
        } catch (RuntimeException $e) {
            $thrown = $e;
        } finally {
            $armed = false;
        }

        $this->assertNotNull($thrown, 'the backfill did not fail');
        $this->assertSame('the second chunk failed', $thrown->getMessage());
        $this->assertSame(0, DB::table('users')->where('role', 'owner')->count());
    }

    // ------------------------------------------------ existing ownership

    public function test_a_re_run_only_promotes_in_teams_without_an_owner(): void
    {
        $migration = $this->migration();

        $a = $this->team('A');
        $this->user($a, 'a-old@example.com', '2026-01-01 00:00:00');
        $this->user($a, 'a-middle@example.com', '2026-02-01 00:00:00');
        $aYoungest = $this->user($a, 'a-young@example.com', '2026-03-01 00:00:00');

        $b = $this->team('B');
        $bOldest = $this->user($b, 'b-old@example.com', '2026-01-01 00:00:00');
        $this->user($b, 'b-young@example.com', '2026-02-01 00:00:00');

        $c = $this->team('C');
        $cOwner = $this->user($c, 'c-old@example.com', '2026-01-01 00:00:00');
        $this->user($c, 'c-young@example.com', '2026-02-01 00:00:00');

        DB::table('users')->update(['role' => 'member']);
        DB::table('users')->whereIn('id', [$aYoungest, $cOwner])->update(['role' => 'owner']);

        $migration->up();

        $this->assertSame([$aYoungest], $this->ownersOf($a));
        $this->assertSame([$bOldest], $this->ownersOf($b));
        $this->assertSame([$cOwner], $this->ownersOf($c));
        $this->assertSame(3, DB::table('users')->where('role', 'owner')->count());
    }
}
