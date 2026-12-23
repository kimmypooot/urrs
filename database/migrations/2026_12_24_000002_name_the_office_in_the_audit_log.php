<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An audit entry says which office's record it is about: OR numbers repeat between offices.
 * Earlier entries stay blank, because their office was never recorded and is not guessed. Not a
 * foreign key: the trail neither stops an office from being deleted nor changes when one is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('audit_log', 'office_id')) {
            Schema::table('audit_log', function (Blueprint $table) {
                $table->unsignedInteger('office_id')->nullable()->index('idx_al_office');
            });
        }
    }

    public function down(): void
    {
        Schema::table('audit_log', function (Blueprint $table) {
            $table->dropIndex('idx_al_office');
            $table->dropColumn('office_id');
        });
    }
};
