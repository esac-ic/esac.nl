<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // when the treasurer deactivated the relation of a member who left (e-Boekhouden can't delete relations)
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('eboekhouden_deactivated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('eboekhouden_deactivated_at');
        });
    }
};
