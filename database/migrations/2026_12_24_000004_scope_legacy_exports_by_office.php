<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A legacy export belongs to the office whose receipts it holds, so one office cannot list or download another's. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('legacy_exports', 'office_id')) {
            Schema::table('legacy_exports', function (Blueprint $table) {
                $table->unsignedInteger('office_id')->nullable()->after('id');
                $table->foreign('office_id')->references('id')->on('offices')->cascadeOnUpdate();
            });
        }

        // The office of the receipts in it, when they are all of one office. Any other export
        // (several offices, or a failed one with no receipts) stays without one: administrators only.
        DB::statement('UPDATE legacy_exports e JOIN (
                SELECT i.export_id, MIN(h.office_id) AS office_id
                  FROM legacy_export_items i LEFT JOIN or_headers h ON h.id = i.header_id
                 GROUP BY i.export_id
                HAVING COUNT(*) = COUNT(h.office_id) AND COUNT(DISTINCT h.office_id) = 1
            ) o ON o.export_id = e.id
            SET e.office_id = o.office_id WHERE e.office_id IS NULL');
    }

    public function down(): void
    {
        Schema::table('legacy_exports', function (Blueprint $table) {
            $table->dropForeign(['office_id']);
            $table->dropColumn('office_id');
        });
    }
};
