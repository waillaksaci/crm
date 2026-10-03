<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * On SQLite, adding or dropping a foreign key and changing a column each
     * rebuild the table: copy it, drop the original, rename the copy. Two
     * things go wrong if that is left alone.
     *
     * Rows referencing the table with ON DELETE CASCADE would be deleted by
     * the drop, unless foreign keys are switched off, and SQLite ignores the
     * switch inside a transaction. Laravel does not wrap SQLite migrations in
     * one; this refuses to run if something else has.
     *
     * The rebuild also drops enum CHECK constraints, which SQLite cannot add
     * back later. restateEnum() redeclares the column in every rebuild so the
     * constraint is written again.
     */
    public function up(): void
    {
        $this->refuseInsideTransaction();

        // A run that failed after this step leaves the column behind; skipping
        // lets the data be fixed and the migration run again.
        if (! Schema::hasColumn('activities', 'team_id')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->foreignId('team_id')->nullable()->constrained();
                $this->restateEnum($table);
            });
        }

        // One transaction for the backfill and the check, so a disagreement
        // undoes the backfill. Closed before the schema change below.
        DB::transaction(function () {
            DB::update('update activities set team_id = (select team_id from users where users.id = activities.user_id)');

            $this->verifyAgainstSubjects();
        });

        $this->refuseInsideTransaction();

        Schema::table('activities', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable(false)->change();
            $this->restateEnum($table);
        });
    }

    public function down(): void
    {
        $this->refuseInsideTransaction();

        if (Schema::hasColumn('activities', 'team_id')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropForeign(['team_id']);
                $table->dropColumn('team_id');
                $this->restateEnum($table);
            });
        }
    }

    /**
     * Every activity must carry the team of the user who owns its subject.
     *
     * Goes through the subject's user_id rather than the subject's own
     * team_id, because the subject tables are migrated after this one and
     * have no team_id yet. Activities whose subject no longer exists, or
     * whose subject_type is not one of the three morph aliases, have no owner
     * to compare against; they are counted and left, not treated as errors.
     * The table names are the morph aliases as they stand today.
     */
    protected function verifyAgainstSubjects(): void
    {
        $checked = 0;
        $disagreeing = 0;

        foreach (['customers', 'leads', 'deals'] as $subject) {
            $owned = DB::table('activities as a')
                ->join("{$subject} as s", 's.id', '=', 'a.subject_id')
                ->join('users as u', 'u.id', '=', 's.user_id')
                ->where('a.subject_type', $subject);

            $checked += (clone $owned)->count();

            $disagreeing += (clone $owned)
                ->where(fn ($query) => $query
                    ->whereNull('a.team_id')
                    ->orWhereColumn('a.team_id', '!=', 'u.team_id'))
                ->count();
        }

        $skipped = DB::table('activities')->count() - $checked;

        Log::info("activities.team_id check: verified {$checked}, skipped {$skipped} (subject missing or unknown subject type).");

        if ($disagreeing > 0) {
            throw new RuntimeException(
                "{$disagreeing} activities have a team_id that differs from the team of their subject's owner. "
                .'Nothing was changed: fix those rows and run the migration again.'
            );
        }
    }

    /**
     * The values are written out rather than read from App\Enums\ActivityType,
     * so a later change to the enum cannot rewrite what this migration does.
     */
    protected function restateEnum(Blueprint $table): void
    {
        $table->enum('type', ['note', 'call', 'email', 'meeting'])->change();
    }

    protected function refuseInsideTransaction(): void
    {
        if (DB::transactionLevel() > 0) {
            throw new RuntimeException(
                'This migration rebuilds a table on SQLite and must not run inside a transaction: '
                .'with foreign keys enforced, the rebuild would cascade-delete rows that reference it.'
            );
        }
    }
};
