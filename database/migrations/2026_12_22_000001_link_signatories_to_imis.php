<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A signatory pulled from IMIS keeps its IMIS user id, so a later sync updates the same person instead of adding a second one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signatories', function (Blueprint $table) {
            $table->unsignedBigInteger('imis_user_id')->nullable()->after('is_bonded');
        });
    }

    public function down(): void
    {
        Schema::table('signatories', function (Blueprint $table) {
            $table->dropColumn('imis_user_id');
        });
    }
};
