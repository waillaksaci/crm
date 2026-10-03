<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The one that matters most: contacts and deals reference customers with
     * ON DELETE CASCADE and leads.customer_id with ON DELETE SET NULL, so a
     * rebuild with foreign keys on would delete every contact and deal and
     * detach every converted lead. See add_team_id_to_activities_table for
     * why it must not run inside a transaction and why the enum is restated.
     */
    public function up(): void
    {
        $this->refuseInsideTransaction();

        // A run that failed after this step leaves the column behind; skipping
        // lets the data be fixed and the migration run again.
        if (! Schema::hasColumn('customers', 'team_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->foreignId('team_id')->nullable()->constrained();
                $this->restateEnum($table);
            });
        }

        DB::transaction(function () {
            DB::update('update customers set team_id = (select team_id from users where users.id = customers.user_id)');
        });

        $this->refuseInsideTransaction();

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable(false)->change();
            $this->restateEnum($table);
        });
    }

    public function down(): void
    {
        $this->refuseInsideTransaction();

        if (Schema::hasColumn('customers', 'team_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropForeign(['team_id']);
                $table->dropColumn('team_id');
                $this->restateEnum($table);
            });
        }
    }

    /**
     * The values are written out rather than read from App\Enums\CustomerStatus,
     * so a later change to the enum cannot rewrite what this migration does.
     */
    protected function restateEnum(Blueprint $table): void
    {
        $table->enum('status', ['active', 'inactive'])
            ->default('active')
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
