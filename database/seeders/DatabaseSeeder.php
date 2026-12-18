<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Nothing to seed: staff come from IMIS at sign-in, and the legacy URRS data
 * will come from import commands (see docs/migration-plan.md).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        //
    }
}
