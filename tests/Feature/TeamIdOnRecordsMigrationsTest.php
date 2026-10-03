<?php

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * DatabaseMigrations rather than RefreshDatabase: these migrations rebuild
 * tables, and a wrapping transaction is exactly what they refuse. On SQLite a
 * rebuild inside one would cascade-delete everything that references the
 * table, contacts and deals included.
 */
class TeamIdOnRecordsMigrationsTest extends TestCase
{
    use DatabaseMigrations;

    /** In the order they run. Rolling back goes the other way. */
    protected const MIGRATIONS = [
        'activities' => '2026_10_03_140000_add_team_id_to_activities_table',
        'deals' => '2026_10_03_140100_add_team_id_to_deals_table',
        'leads' => '2026_10_03_140200_add_team_id_to_leads_table',
        'customers' => '2026_10_03_140300_add_team_id_to_customers_table',
    ];

    protected function migration(string $table): Migration
    {
        return require database_path('migrations/'.self::MIGRATIONS[$table].'.php');
    }

    protected function migrateUp(): void
    {
        foreach (array_keys(self::MIGRATIONS) as $table) {
            $this->migration($table)->up();
        }
    }

    protected function rollBack(): void
    {
        foreach (array_reverse(array_keys(self::MIGRATIONS)) as $table) {
            $this->migration($table)->down();
        }
    }

    protected function insertTeam(string $name): int
    {
        return DB::table('teams')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function insertUser(string $name, int $teamId): int
    {
        return DB::table('users')->insertGetId([
            'name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'x',
            'team_id' => $teamId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Two users in two teams, each with a customer, a deal, leads and
     * activities, inserted into tables that have no team_id yet. Returns the
     * ids the assertions need.
     *
     * @return array<string, int>
     */
    protected function insertRecordsFromBeforeTeams(): array
    {
        $now = now();
        $teamA = $this->insertTeam('A');
        $teamB = $this->insertTeam('B');
        $alice = $this->insertUser('Alice', $teamA);
        $bob = $this->insertUser('Bob', $teamB);

        $customer = DB::table('customers')->insertGetId([
            'user_id' => $alice, 'company_name' => 'Alice Ltd', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $bobsCustomer = DB::table('customers')->insertGetId([
            'user_id' => $bob, 'company_name' => 'Bob Ltd', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('contacts')->insert([
            'customer_id' => $customer, 'first_name' => 'Con', 'last_name' => 'Tact', 'is_primary' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $deal = DB::table('deals')->insertGetId([
            'customer_id' => $customer, 'user_id' => $alice, 'title' => 'Alice deal', 'stage' => 'proposal',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $bobsDeal = DB::table('deals')->insertGetId([
            'customer_id' => $bobsCustomer, 'user_id' => $bob, 'title' => 'Bob deal',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $convertedLead = DB::table('leads')->insertGetId([
            'user_id' => $alice, 'customer_id' => $customer, 'name' => 'Converted', 'status' => 'converted',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $lead = DB::table('leads')->insertGetId([
            'user_id' => $bob, 'name' => 'Open lead', 'status' => 'contacted', 'created_at' => $now, 'updated_at' => $now,
        ]);

        foreach ([
            [$alice, 'customers', $customer], [$alice, 'deals', $deal], [$alice, 'leads', $convertedLead],
            [$bob, 'customers', $bobsCustomer], [$bob, 'deals', $bobsDeal], [$bob, 'leads', $lead],
        ] as [$user, $type, $subject]) {
            DB::table('activities')->insert([
                'user_id' => $user, 'subject_type' => $type, 'subject_id' => $subject,
                'type' => 'call', 'body' => "On {$type}", 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        return compact('teamA', 'teamB', 'alice', 'bob', 'customer', 'deal', 'convertedLead');
    }

    protected function assertEveryRowCarriesItsOwnersTeam(): void
    {
        foreach (array_keys(self::MIGRATIONS) as $table) {
            $this->assertSame(0, DB::table($table)->whereNull('team_id')->count(), "{$table} has rows with no team");

            $wrong = DB::table($table)
                ->join('users', 'users.id', '=', "{$table}.user_id")
                ->whereColumn("{$table}.team_id", '!=', 'users.team_id')
                ->count();

            $this->assertSame(0, $wrong, "{$table} has rows in a team other than their owner's");
        }
    }

    protected function assertEnumConstraintsAreEnforced(): void
    {
        $user = DB::table('users')->value('id');
        $team = DB::table('teams')->value('id');
        $customer = DB::table('customers')->value('id');
        $now = now();

        $this->assertThrows(fn () => DB::table('customers')->insert([
            'user_id' => $user, 'team_id' => $team, 'company_name' => 'x', 'status' => 'bogus',
            'created_at' => $now, 'updated_at' => $now,
        ]), QueryException::class);

        $this->assertThrows(fn () => DB::table('leads')->insert([
            'user_id' => $user, 'team_id' => $team, 'name' => 'x', 'status' => 'bogus',
            'created_at' => $now, 'updated_at' => $now,
        ]), QueryException::class);

        $this->assertThrows(fn () => DB::table('deals')->insert([
            'customer_id' => $customer, 'user_id' => $user, 'team_id' => $team, 'title' => 'x', 'stage' => 'bogus',
            'created_at' => $now, 'updated_at' => $now,
        ]), QueryException::class);

        $this->assertThrows(fn () => DB::table('activities')->insert([
            'user_id' => $user, 'team_id' => $team, 'subject_type' => 'customers', 'subject_id' => $customer,
            'type' => 'bogus', 'body' => 'x', 'created_at' => $now, 'updated_at' => $now,
        ]), QueryException::class);
    }

    public function test_every_row_survives_and_carries_its_owners_team(): void
    {
        $this->rollBack();
        $ids = $this->insertRecordsFromBeforeTeams();

        $this->migrateUp();

        $this->assertSame(2, DB::table('customers')->count());
        $this->assertSame(1, DB::table('contacts')->count());
        $this->assertSame(2, DB::table('deals')->count());
        $this->assertSame(2, DB::table('leads')->count());
        $this->assertSame(6, DB::table('activities')->count());

        $this->assertEveryRowCarriesItsOwnersTeam();
        $this->assertSame($ids['teamA'], DB::table('customers')->where('id', $ids['customer'])->value('team_id'));

        // The customers rebuild must not have cascaded into what references it.
        $this->assertDatabaseHas('contacts', ['customer_id' => $ids['customer'], 'first_name' => 'Con']);
        $this->assertDatabaseHas('deals', ['id' => $ids['deal'], 'customer_id' => $ids['customer']]);
        $this->assertDatabaseHas('leads', ['id' => $ids['convertedLead'], 'customer_id' => $ids['customer']]);

        // Activities are in the team of the record they were logged against.
        $this->assertSame(
            0,
            DB::table('activities as a')
                ->join('deals as s', 's.id', '=', 'a.subject_id')
                ->where('a.subject_type', 'deals')
                ->whereColumn('a.team_id', '!=', 's.team_id')
                ->count()
        );

        foreach (array_keys(self::MIGRATIONS) as $table) {
            $column = collect(Schema::getColumns($table))->firstWhere('name', 'team_id');
            $this->assertFalse($column['nullable'], "{$table}.team_id is nullable");
        }

        // The subject index on activities came through the rebuilds.
        $this->assertTrue(
            collect(Schema::getIndexes('activities'))->contains(fn ($index) => $index['columns'] === ['subject_type', 'subject_id'])
        );

        $this->assertEnumConstraintsAreEnforced();
    }

    public function test_rolling_back_and_migrating_again_loses_nothing(): void
    {
        $this->rollBack();
        $ids = $this->insertRecordsFromBeforeTeams();
        $this->migrateUp();

        $this->rollBack();

        foreach (array_keys(self::MIGRATIONS) as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'team_id'), "{$table} still has team_id");
        }
        $this->assertSame(2, DB::table('customers')->count());
        $this->assertSame(1, DB::table('contacts')->count());
        $this->assertSame(2, DB::table('deals')->count());
        $this->assertSame(2, DB::table('leads')->count());
        $this->assertSame(6, DB::table('activities')->count());
        $this->assertDatabaseHas('leads', ['id' => $ids['convertedLead'], 'customer_id' => $ids['customer']]);

        $this->migrateUp();

        $this->assertEveryRowCarriesItsOwnersTeam();
        $this->assertSame(1, DB::table('contacts')->count());
        $this->assertEnumConstraintsAreEnforced();
    }

    public function test_each_migration_refuses_to_run_inside_a_transaction(): void
    {
        foreach (array_keys(self::MIGRATIONS) as $table) {
            foreach (['up', 'down'] as $direction) {
                DB::beginTransaction();

                try {
                    $this->migration($table)->{$direction}();
                    $this->fail("{$table} {$direction}() ran inside a transaction");
                } catch (RuntimeException $e) {
                    $this->assertStringContainsString('must not run inside a transaction', $e->getMessage());
                } finally {
                    DB::rollBack();
                }
            }
        }
    }

    public function test_the_activities_check_throws_on_a_mismatched_row_and_can_be_fixed_and_rerun(): void
    {
        $this->rollBack();

        $now = now();
        $teamA = $this->insertTeam('A');
        $teamB = $this->insertTeam('B');
        $alice = $this->insertUser('Alice', $teamA);
        $bob = $this->insertUser('Bob', $teamB);
        $bobsCustomer = DB::table('customers')->insertGetId([
            'user_id' => $bob, 'company_name' => 'Bob Ltd', 'created_at' => $now, 'updated_at' => $now,
        ]);
        // Logged by Alice against Bob's customer: the invariant the application
        // enforces, broken by a row that got in some other way.
        $activity = DB::table('activities')->insertGetId([
            'user_id' => $alice, 'subject_type' => 'customers', 'subject_id' => $bobsCustomer,
            'type' => 'note', 'body' => 'Mismatched', 'created_at' => $now, 'updated_at' => $now,
        ]);

        try {
            $this->migration('activities')->up();
            $this->fail('the mismatched row was not caught');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 activities have a team_id that differs', $e->getMessage());
        }

        // The backfill was undone with the check; the row is still there.
        $this->assertTrue(Schema::hasColumn('activities', 'team_id'));
        $this->assertNull(DB::table('activities')->where('id', $activity)->value('team_id'));

        // Fix the data and run it again: step one is skipped, the rest completes.
        DB::table('activities')->where('id', $activity)->update(['user_id' => $bob]);
        $this->migration('activities')->up();

        $this->assertSame($teamB, DB::table('activities')->where('id', $activity)->value('team_id'));
        $column = collect(Schema::getColumns('activities'))->firstWhere('name', 'team_id');
        $this->assertFalse($column['nullable']);
    }

    public function test_the_activities_check_skips_orphans_and_unknown_subjects_and_logs_the_count(): void
    {
        $this->rollBack();

        $now = now();
        $team = $this->insertTeam('A');
        $alice = $this->insertUser('Alice', $team);
        $customer = DB::table('customers')->insertGetId([
            'user_id' => $alice, 'company_name' => 'Alice Ltd', 'created_at' => $now, 'updated_at' => $now,
        ]);

        foreach ([['customers', $customer], ['customers', 9999], ['widgets', 1]] as [$type, $subject]) {
            DB::table('activities')->insert([
                'user_id' => $alice, 'subject_type' => $type, 'subject_id' => $subject,
                'type' => 'note', 'body' => "On {$type} {$subject}", 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Log::spy();

        $this->migration('activities')->up();

        // Orphans and unknown subjects cannot disagree with an owner that is not
        // there; they are backfilled from their author and counted.
        $this->assertSame(3, DB::table('activities')->where('team_id', $team)->count());
        Log::shouldHaveReceived('info')
            ->withArgs(fn (string $message) => str_contains($message, 'verified 1, skipped 2'))
            ->once();
    }
}
