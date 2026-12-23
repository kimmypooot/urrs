<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Deleting a receipt of a used-up OR range waits for a bonded officer: who asked and why, who decided and what they said. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('or_deletion_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('office_id');
            $t->unsignedBigInteger('header_id')->index(); // no foreign key: the receipt goes once approved, the request stays
            $t->string('or_no', 10);
            $t->longText('receipt'); // as it stood when asked for
            $t->string('reason');
            $t->string('requested_by', 64);
            $t->dateTime('requested_at');
            $t->string('status', 10)->default('pending');
            $t->string('decided_by', 64)->nullable();
            $t->dateTime('decided_at')->nullable();
            $t->string('remarks')->nullable();
            $t->foreign('office_id')->references('id')->on('offices')->restrictOnDelete();
            $t->index(['office_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('or_deletion_requests');
    }
};
