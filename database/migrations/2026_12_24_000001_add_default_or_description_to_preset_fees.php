<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The description a fee puts on a new receipt. Empty on every existing fee: those keep using the Picker Label. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('preset_fees', function (Blueprint $table) {
            $table->string('or_description', 100)->nullable()->after('shrt_desc');
        });
    }

    public function down(): void
    {
        Schema::table('preset_fees', function (Blueprint $table) {
            $table->dropColumn('or_description');
        });
    }
};
