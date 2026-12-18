<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The receipting tables of the previous URRS (structure only, taken from its
 * production dump and kept as it was so the data can be copied across as is).
 * Everything except `users`: staff now come from IMIS (0001 users stub).
 * Written as SQL because the schema is the contract; later changes are
 * ordinary migrations.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('schema/urrs-baseline.sql'));

        // Some tables reference ones created later in the file.
        Schema::disableForeignKeyConstraints();

        foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $statement) {
            DB::unprepared($statement);
        }

        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach (DB::select("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name NOT IN ('users','sessions','cache','cache_locks','jobs','job_batches','failed_jobs','audit_logs','migrations')") as $table) {
            Schema::drop($table->name);
        }

        Schema::enableForeignKeyConstraints();
    }
};
