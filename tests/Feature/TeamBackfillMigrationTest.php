<?php

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * DatabaseMigrations rather than RefreshDatabase: RefreshDatabase wraps the
 * whole test in a transaction, and the migration under test refuses to run
 * inside one. On SQLite its table rebuild would cascade-delete every
 * customer, lead, deal and activity.
 */
class TeamBackfillMigrationTest extends TestCase
{
    use DatabaseMigrations;

    protected function migration(): Migration
    {
        return require database_path('migrations/2026_10_03_130000_create_teams_table_and_add_team_id_to_users.php');
    }

    /**
     * Invitations and the team_id columns on customers, leads, deals and
     * activities reference teams, so they have to be rolled back before teams
     * can be.
     */
    protected function rollBackTeamIdOnRecords(): void
    {
        foreach ([
            '2026_10_04_120000_create_invitations_table',
            '2026_10_03_140300_add_team_id_to_customers_table',
            '2026_10_03_140200_add_team_id_to_leads_table',
            '2026_10_03_140100_add_team_id_to_deals_table',
            '2026_10_03_140000_add_team_id_to_activities_table',
        ] as $file) {
            (require database_path("migrations/{$file}.php"))->down();
        }
    }

    public function test_it_gives_users_who_predate_teams_a_team_each_and_keeps_their_records(): void
    {
        $migration = $this->migration();

        // Back to how the database looked before teams existed.
        $this->rollBackTeamIdOnRecords();
        $migration->down();
        $this->assertFalse(Schema::hasTable('teams'));
        $this->assertFalse(Schema::hasColumn('users', 'team_id'));

        $now = now();
        $ada = DB::table('users')->insertGetId([
            'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'password' => 'x',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $grace = DB::table('users')->insertGetId([
            'name' => 'Grace Hopper', 'email' => 'grace@example.com', 'password' => 'x',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('customers')->insert([
            'user_id' => $ada, 'company_name' => 'Analytical Engines Ltd',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $migration->up();

        $adaTeam = DB::table('teams')->where('id', DB::table('users')->where('id', $ada)->value('team_id'))->first();
        $graceTeam = DB::table('teams')->where('id', DB::table('users')->where('id', $grace)->value('team_id'))->first();

        $this->assertSame("Ada Lovelace's team", $adaTeam->name);
        $this->assertSame("Grace Hopper's team", $graceTeam->name);
        $this->assertNotSame($adaTeam->id, $graceTeam->id);
        $this->assertDatabaseCount('teams', 2);

        // The table rebuild must not have cascaded into the users' records.
        $this->assertDatabaseHas('customers', ['user_id' => $ada, 'company_name' => 'Analytical Engines Ltd']);

        $column = collect(Schema::getColumns('users'))->firstWhere('name', 'team_id');
        $this->assertFalse($column['nullable']);
    }

    public function test_it_reaches_every_user_when_there_are_more_than_one_page(): void
    {
        $migration = $this->migration();
        $this->rollBackTeamIdOnRecords();
        $migration->down();

        $now = now();
        $rows = array_map(fn (int $i) => [
            'name' => "User {$i}", 'email' => "user{$i}@example.com", 'password' => 'x',
            'created_at' => $now, 'updated_at' => $now,
        ], range(1, 1100));

        foreach (array_chunk($rows, 200) as $batch) {
            DB::table('users')->insert($batch);
        }

        $migration->up();

        $this->assertDatabaseCount('teams', 1100);
        $this->assertSame(0, DB::table('users')->whereNull('team_id')->count());
        $this->assertSame(1100, DB::table('users')->distinct()->count('team_id'));
    }

    public function test_it_refuses_to_run_inside_a_transaction(): void
    {
        $migration = $this->migration();

        DB::beginTransaction();

        try {
            $migration->up();
            $this->fail('the migration ran inside a transaction');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('must not run inside a transaction', $e->getMessage());
        } finally {
            DB::rollBack();
        }
    }
}
