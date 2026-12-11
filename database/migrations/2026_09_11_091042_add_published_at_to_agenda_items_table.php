<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('agenda_items', function (Blueprint $table) {
            // Empty: hidden. In the future: hidden until then.
            $table->dateTime('published_at')->nullable();
        });

        // Every existing event is already public
        DB::table('agenda_items')->update(['published_at' => DB::raw('created_at')]);
        DB::table('agenda_items')->whereNull('published_at')->update(['published_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agenda_items', function (Blueprint $table) {
            $table->dropColumn('published_at');
        });
    }
};
