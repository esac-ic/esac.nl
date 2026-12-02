<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The member's relation in e-Boekhouden and the state of its sync.
     */
    public function up(): void
    {
        // Prevents failing if migrations before the merge had already ran
        $missing = fn (string $column) => !Schema::hasColumn('users', $column);

        Schema::table('users', function (Blueprint $table) use ($missing) {
            // the relation in e-Boekhouden
            if ($missing('eboekhouden_id')) {
                $table->integer('eboekhouden_id')->nullable();
            }

            // the result of the last sync, so failures show on the treasurer's page
            if ($missing('eboekhouden_synced_at')) {
                $table->timestamp('eboekhouden_synced_at')->nullable();
            }
            if ($missing('eboekhouden_sync_error')) {
                $table->text('eboekhouden_sync_error')->nullable();
            }

            // when the treasurer deactivated the relation of a member who left (e-Boekhouden can't delete relations)
            if ($missing('eboekhouden_deactivated_at')) {
                $table->timestamp('eboekhouden_deactivated_at')->nullable();
            }

            // when the member signed the direct debit mandate (turned on incasso), sent as mandateSignedDate
            if ($missing('incasso_signed_at')) {
                $table->date('incasso_signed_at')->nullable();
            }

            // when the personal data of a former member was removed from e-Boekhouden (eboekhouden:remove-old-data)
            if ($missing('eboekhouden_contact_removed_at')) {
                $table->timestamp('eboekhouden_contact_removed_at')->nullable();
            }
            if ($missing('eboekhouden_anonymised_at')) {
                $table->timestamp('eboekhouden_anonymised_at')->nullable();
            }
        });

        // the real signing date isn't known for current members, the day they signed up is the best guess
        DB::table('users')->where('incasso', true)->whereNull('incasso_signed_at')
            ->update(['incasso_signed_at' => DB::raw('DATE(created_at)')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'eboekhouden_id', 'eboekhouden_synced_at', 'eboekhouden_sync_error', 'eboekhouden_deactivated_at',
                'incasso_signed_at', 'eboekhouden_contact_removed_at', 'eboekhouden_anonymised_at',
            ]);
        });
    }
};
