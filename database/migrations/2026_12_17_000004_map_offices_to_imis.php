<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who issues for which office now comes from IMIS. IMIS sends the person's unit
 * code at sign-in (e.g. ESFO); `offices.imis_code` says which URRS office that
 * is, and the stub user keeps the result in `users.office_id` (what the
 * previous URRS kept by hand). A code with no office here leaves it empty, and
 * the person then follows the installation office, as an unassigned user did.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offices', function (Blueprint $table) {
            $table->string('imis_code', 20)->nullable()->unique()->after('office_name');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('office_id')->nullable()->after('position');
            $table->foreign('office_id')->references('id')->on('offices')->nullOnDelete();
        });

        // The one office on record is the Eastern Samar field office, IMIS unit ESFO.
        DB::table('offices')->whereNull('imis_code')->where('office_name', 'like', '%Eastern Samar%')->limit(1)->update(['imis_code' => 'ESFO']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['office_id']);
            $table->dropColumn('office_id');
        });

        Schema::table('offices', fn (Blueprint $table) => $table->dropColumn('imis_code'));
    }
};
