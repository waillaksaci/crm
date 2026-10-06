<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adding a column with a default is a plain ADD COLUMN on SQLite, not a
     * table rebuild, so the users foreign keys are not at risk here. Every
     * existing user starts as a member, then each team's oldest member is made
     * its owner: the same order UserDeletionService uses to pick a successor.
     *
     * A team that already has an owner is left alone, so a re-run only
     * promotes in teams that have none: it never creates a second owner, and
     * it repairs a run whose backfill rolled back after the column was added.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 16)->default('member');
            });
        }

        DB::transaction(function () {
            // Keyed by team_id for the lookup below.
            $ownedTeams = DB::table('users')
                ->where('role', 'owner')
                ->distinct()
                ->pluck('team_id')
                ->flip()
                ->all();

            // Read to completion before writing, so the updates below cannot
            // disturb the order being walked.
            $users = DB::table('users')
                ->select('id', 'team_id')
                ->orderBy('team_id')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            $ownerIds = [];
            $previousTeamId = null;

            foreach ($users as $user) {
                if ($user->team_id === $previousTeamId) {
                    continue;
                }

                $previousTeamId = $user->team_id;

                if (! isset($ownedTeams[$user->team_id])) {
                    $ownerIds[] = $user->id;
                }
            }

            foreach (array_chunk($ownerIds, 500) as $chunk) {
                DB::table('users')->whereIn('id', $chunk)->update(['role' => 'owner']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
