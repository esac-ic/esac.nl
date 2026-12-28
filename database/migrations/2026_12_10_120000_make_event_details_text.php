<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A log entry is kept whole instead of being cut to 255 characters (long names, many changed fields).
     */
    public function up(): void
    {
        Schema::table('user_event_log_entries', function (Blueprint $table) {
            $table->text('event_details')->change();
        });
    }

    public function down(): void
    {
        Schema::table('user_event_log_entries', function (Blueprint $table) {
            $table->string('event_details')->change();
        });
    }
};
