<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Only a bonded collecting officer may be named as the collecting officer on a receipt; everyone already listed stays eligible until an office says otherwise. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signatories', function (Blueprint $table) {
            $table->boolean('is_bonded')->default(true)->after('designation');
        });
    }

    public function down(): void
    {
        Schema::table('signatories', function (Blueprint $table) {
            $table->dropColumn('is_bonded');
        });
    }
};
