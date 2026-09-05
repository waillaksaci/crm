<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('expected_close_date');
        });

        // Existing won/lost deals never recorded when they closed, so their
        // last write is the closest thing we have.
        DB::table('deals')
            ->whereIn('stage', ['won', 'lost'])
            ->update(['closed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });
    }
};
