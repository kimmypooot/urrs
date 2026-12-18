<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The previous URRS keyed or_low_alert_acks to users.username. The stub users
 * table keeps username unique, so the same foreign key holds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('or_low_alert_acks', function ($table) {
            $table->foreign('username', 'fk_olaa_user')->references('username')->on('users')->cascadeOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('or_low_alert_acks', fn ($table) => $table->dropForeign('fk_olaa_user'));
    }
};
