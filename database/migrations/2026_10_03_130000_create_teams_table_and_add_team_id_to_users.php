<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * On SQLite, adding or dropping a foreign key and changing a column all
     * rebuild the users table: copy it, drop the original, rename the copy.
     * customers, leads, deals and activities reference users with ON DELETE
     * CASCADE, so that drop would delete every one of their rows unless
     * foreign keys are switched off, and SQLite ignores the switch inside a
     * transaction. Laravel does not wrap SQLite migrations in one; this
     * refuses to run if something else has.
     */
    public function up(): void
    {
        $this->refuseInsideTransaction();

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->constrained();
        });

        // Its own transaction, closed before the schema change below. Each
        // user gets a team of their own, so nothing is shared yet. eachById
        // pages by id rather than offset: the rows being filled in leave the
        // whereNull set, which would make offset paging skip some.
        DB::transaction(function () {
            DB::table('users')->whereNull('team_id')->eachById(function ($user) {
                $teamId = DB::table('teams')->insertGetId([
                    'name' => Str::limit($user->name, 240, '')."'s team",
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('users')->where('id', $user->id)->update(['team_id' => $teamId]);
            });
        });

        $this->refuseInsideTransaction();

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        $this->refuseInsideTransaction();

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['team_id']);
            $table->dropColumn('team_id');
        });

        Schema::dropIfExists('teams');
    }

    protected function refuseInsideTransaction(): void
    {
        if (DB::transactionLevel() > 0) {
            throw new RuntimeException(
                'This migration rebuilds the users table on SQLite and must not run inside a transaction: '
                .'with foreign keys enforced, the rebuild would cascade-delete customers, leads, deals and activities.'
            );
        }
    }
};
