<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every receipt, line, OR number range and recycled number belongs to an office. Without one it counted
 * in the regional totals but in no office's, and the unique key let its OR number be used again.
 */
return new class extends Migration
{
    private const TABLES = ['or_headers', 'or_items', 'or_number_ranges', 'recycled_or_numbers'];

    public function up(): void
    {
        // Whose they are is not for a migration to guess: stop before anything is changed.
        $unowned = array_filter(array_combine(self::TABLES, array_map(fn ($table) => DB::table($table)->whereNull('office_id')->count(), self::TABLES)));
        if ($unowned) {
            throw new RuntimeException('Some records have no office, so nothing was changed. Set their office_id first, then migrate again: '
                .implode(', ', array_map(fn ($table, $count) => "{$table} ({$count})", array_keys($unowned), $unowned)).'.');
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedInteger('office_id')->nullable(false)->change());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedInteger('office_id')->nullable()->change());
        }
    }
};
