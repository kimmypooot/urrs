<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The earlier widening took the varchar(20) "who" columns to 64, the length IMIS
 * allows. A few were varchar(50) (deposits, remarks, DCAR, RAAF); a username
 * of 51 to 64 characters would fail the first save that stores it. Widening
 * loses nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $columns = DB::select(
            "SELECT table_name AS t, column_name AS c, is_nullable AS n FROM information_schema.columns
              WHERE table_schema = DATABASE() AND data_type = 'varchar' AND character_maximum_length < 64
                AND (column_name LIKE '%\\_by' OR (column_name = 'username' AND table_name = 'login_attempts'))"
        );

        foreach ($columns as $column) {
            DB::statement(sprintf(
                'ALTER TABLE `%s` MODIFY `%s` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci %s',
                $column->t, $column->c, $column->n === 'YES' ? 'NULL DEFAULT NULL' : 'NOT NULL'
            ));
        }
    }

    public function down(): void
    {
        // Narrowing could cut a longer username, so it is not undone.
    }
};
