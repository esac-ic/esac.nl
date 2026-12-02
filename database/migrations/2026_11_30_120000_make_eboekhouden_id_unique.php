<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One relation in e-Boekhouden belongs to one member. The sync checks this before linking, the index makes sure
     * two syncs at the same moment (a queued listener and the treasurer's Sync button) can't both link it.
     */
    public function up(): void
    {
        $duplicates = DB::table('users')
            ->whereNotNull('eboekhouden_id')
            ->select('eboekhouden_id', DB::raw('GROUP_CONCAT(id ORDER BY id) AS user_ids'))
            ->groupBy('eboekhouden_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();
        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Several members are linked to the same e-Boekhouden relation. Set eboekhouden_id to NULL for all but '
                . 'the right member, then migrate again: '
                . $duplicates->map(fn ($row) => "relation {$row->eboekhouden_id}: users {$row->user_ids}")->implode('; ')
            );
        }

        if (!$this->hasUniqueIndex()) {
            Schema::table('users', fn (Blueprint $table) => $table->unique('eboekhouden_id'));
        }
    }

    public function down(): void
    {
        if ($this->hasUniqueIndex()) {
            Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['eboekhouden_id']));
        }
    }

    private function hasUniqueIndex(): bool
    {
        return collect(DB::select("SHOW INDEX FROM users WHERE Column_name = 'eboekhouden_id' AND Non_unique = 0"))->isNotEmpty();
    }
};
