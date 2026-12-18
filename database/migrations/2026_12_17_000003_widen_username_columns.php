<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The previous URRS kept usernames in varchar(20). IMIS allows 64, and a longer
 * one would fail the first receipt, cancel or audit entry that stores it, so
 * every "who" column is widened to match. Nothing is lost by widening.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MariaDB will not change a column a foreign key uses, even with checks off.
        Schema::table('or_low_alert_acks', fn ($table) => $table->dropForeign('fk_olaa_user'));
        Schema::disableForeignKeyConstraints();

        $columns = DB::select(
            "SELECT table_name AS t, column_name AS c, is_nullable AS n FROM information_schema.columns
              WHERE table_schema = DATABASE() AND column_type = 'varchar(20)'
                AND (column_name LIKE '%\\_by' OR (column_name = 'username' AND table_name IN ('audit_log','or_low_alert_acks')))"
        );

        foreach ($columns as $column) {
            DB::statement(sprintf(
                'ALTER TABLE `%s` MODIFY `%s` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci %s',
                $column->t, $column->c, $column->n === 'YES' ? 'NULL DEFAULT NULL' : 'NOT NULL'
            ));
        }

        Schema::enableForeignKeyConstraints();

        Schema::table('or_low_alert_acks', fn ($table) => $table->foreign('username', 'fk_olaa_user')->references('username')->on('users')->cascadeOnDelete()->cascadeOnUpdate());
    }

    public function down(): void
    {
        // Narrowing could cut a longer username, so it is not undone.
    }
};
