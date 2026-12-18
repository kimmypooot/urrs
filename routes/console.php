<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automated backups: the pass decides what is due, so running it often costs nothing.
Schedule::command('backup:run')->everyFifteenMinutes()->withoutOverlapping();
