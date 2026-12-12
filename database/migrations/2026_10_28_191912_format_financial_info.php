<?php

use App\Models\User;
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
        DB::table('users')->whereNotNull('IBAN')->orderBy('id')->each(function ($user) {
            $iban = User::normalizeIban($user->IBAN);
            if ($iban !== $user->IBAN) {
                DB::table('users')->where('id', $user->id)->update(['IBAN' => $iban]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('BIC');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('BIC', 255)->nullable();
        });
    }
};
