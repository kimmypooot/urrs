<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An import batch belongs to the office that uploaded it, so one office cannot read or undo another's. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('legacy_import_batches', 'office_id')) {
            Schema::table('legacy_import_batches', function (Blueprint $table) {
                $table->unsignedInteger('office_id')->nullable()->after('id');
                $table->foreign('office_id')->references('id')->on('offices')->cascadeOnUpdate();
            });
        }

        // The office of the receipts it imported; a batch that imported none goes to the first office, like the receipts did.
        DB::statement('UPDATE legacy_import_batches b SET office_id = COALESCE(
            (SELECT h.office_id FROM legacy_import_records r JOIN or_headers h ON h.id = r.header_id WHERE r.batch_id = b.id AND h.office_id IS NOT NULL LIMIT 1),
            (SELECT MIN(id) FROM offices))');
    }

    public function down(): void
    {
        Schema::table('legacy_import_batches', function (Blueprint $table) {
            $table->dropForeign(['office_id']);
            $table->dropColumn('office_id');
        });
    }
};
