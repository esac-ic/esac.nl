<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('incasso_signed_at')->nullable();
        });

        DB::table('users')->where('incasso', true)->whereNull('incasso_signed_at')
            ->update(['incasso_signed_at' => DB::raw('DATE(created_at)')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('incasso_signed_at');
        });
    }
};
