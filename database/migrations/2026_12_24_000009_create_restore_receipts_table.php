<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a restore undid: receipts made, changed or deleted after the backup, until each office has dealt with them. */
return new class extends Migration
{
    public function up(): void
    {
        // A restore keeps this table when the backup has none, but not the record that this migration ran.
        if (Schema::hasTable('restore_receipts')) {
            return;
        }

        Schema::create('restore_receipts', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('office_id')->nullable();   // no foreign keys: the office or fund may be newer than the backup
            $t->string('kind', 10);
            $t->string('or_no', 10);
            $t->date('or_date')->nullable();
            $t->string('payor')->nullable();
            $t->string('fund_no', 5)->nullable();
            $t->decimal('total', 15, 2)->default(0);
            $t->boolean('is_cancelled')->default(false);
            $t->string('created_by', 64)->nullable();
            $t->string('restored_from');
            $t->dateTime('restored_at');
            $t->string('done_by', 64)->nullable();
            $t->dateTime('done_at')->nullable();
            $t->index(['office_id', 'or_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_receipts');
    }
};
