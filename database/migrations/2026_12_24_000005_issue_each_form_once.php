<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The issue form a receipt came from: the same form sent twice cannot become two receipts. Receipts from before have none. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('or_headers', 'request_uid')) {
            Schema::table('or_headers', function (Blueprint $table) {
                $table->char('request_uid', 32)->nullable();
                $table->unique('request_uid', 'uq_orh_request_uid');
            });
        }
    }

    public function down(): void
    {
        Schema::table('or_headers', function (Blueprint $table) {
            $table->dropUnique('uq_orh_request_uid');
            $table->dropColumn('request_uid');
        });
    }
};
