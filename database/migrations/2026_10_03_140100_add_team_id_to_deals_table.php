<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * See add_team_id_to_activities_table for why a SQLite rebuild must not
     * run inside a transaction and why the enum is restated.
     */
    public function up(): void
    {
        $this->refuseInsideTransaction();

        // A run that failed after this step leaves the column behind; skipping
        // lets the data be fixed and the migration run again.
        if (! Schema::hasColumn('deals', 'team_id')) {
            Schema::table('deals', function (Blueprint $table) {
                $table->foreignId('team_id')->nullable()->constrained();
                $this->restateEnum($table);
            });
        }

        DB::transaction(function () {
            DB::update('update deals set team_id = (select team_id from users where users.id = deals.user_id)');
        });

        $this->refuseInsideTransaction();

        Schema::table('deals', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable(false)->change();
            $this->restateEnum($table);
        });
    }

    public function down(): void
    {
        $this->refuseInsideTransaction();

        if (Schema::hasColumn('deals', 'team_id')) {
            Schema::table('deals', function (Blueprint $table) {
                $table->dropForeign(['team_id']);
                $table->dropColumn('team_id');
                $this->restateEnum($table);
            });
        }
    }

    /**
     * The values are written out rather than read from App\Enums\DealStage,
     * so a later change to the enum cannot rewrite what this migration does.
     */
    protected function restateEnum(Blueprint $table): void
    {
        $table->enum('stage', ['prospecting', 'qualification', 'proposal', 'negotiation', 'won', 'lost'])
            ->default('prospecting')
            ->change();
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
