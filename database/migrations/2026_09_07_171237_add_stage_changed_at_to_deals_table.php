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
            $table->timestamp('stage_changed_at')->nullable()->after('stage');
        });

        // Existing deals never recorded when they entered their stage, so
        // their last write is the closest proxy available.
        DB::table('deals')->update(['stage_changed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('stage_changed_at');
        });
    }
};
