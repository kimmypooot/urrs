<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** OR forms come in counted sets: every range has a last number, not before its first. A new range waits to be activated. */
return new class extends Migration
{
    private const PROPER = "range_start REGEXP '^[0-9]+$' AND range_end REGEXP '^[0-9]+$' AND CAST(range_end AS UNSIGNED) >= CAST(range_start AS UNSIGNED)";

    public function up(): void
    {
        // The last number is on the paper forms, not for a migration to guess: stop before anything is changed.
        $bad = DB::table('or_number_ranges')->whereRaw('NOT COALESCE('.self::PROPER.', 0)')->pluck('range_start', 'id');
        if ($bad->isNotEmpty()) {
            throw new RuntimeException('Some OR number ranges have no proper ending number, so nothing was changed. Correct them first, then migrate again: '
                .$bad->map(fn ($start, $id) => "{$start} (id {$id})")->implode(', ').'.');
        }

        Schema::table('or_number_ranges', function (Blueprint $t) {
            $t->string('range_end', 10)->nullable(false)->change();
            $t->boolean('is_active')->default(false)->change();
        });
        DB::statement('ALTER TABLE or_number_ranges ADD CONSTRAINT chk_or_range_numbers CHECK ('.self::PROPER.')');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE or_number_ranges DROP CONSTRAINT chk_or_range_numbers');
        Schema::table('or_number_ranges', function (Blueprint $t) {
            $t->string('range_end', 10)->nullable()->change();
            $t->boolean('is_active')->default(true)->change();
        });
    }
};
