<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // the result of the last e-Boekhouden sync, so failures show on the treasurer's page
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('eboekhouden_synced_at')->nullable();
            $table->text('eboekhouden_sync_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['eboekhouden_synced_at', 'eboekhouden_sync_error']);
        });
    }
};
