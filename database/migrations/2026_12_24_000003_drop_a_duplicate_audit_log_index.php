<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The previous URRS indexed audit_log.created_at twice; idx_al_created_at stays. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('audit_log', 'idx_aud_created') && Schema::hasIndex('audit_log', 'idx_al_created_at')) {
            Schema::table('audit_log', fn (Blueprint $table) => $table->dropIndex('idx_aud_created'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasIndex('audit_log', 'idx_aud_created')) {
            Schema::table('audit_log', fn (Blueprint $table) => $table->index('created_at', 'idx_aud_created'));
        }
    }
};
