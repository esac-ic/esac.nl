<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // when the personal data of a former member was removed from e-Boekhouden (eboekhouden:remove-old-data)
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('eboekhouden_contact_removed_at')->nullable();
            $table->timestamp('eboekhouden_anonymised_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['eboekhouden_contact_removed_at', 'eboekhouden_anonymised_at']);
        });
    }
};
