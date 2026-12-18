<?php

namespace App\Console\Commands;

use App\Services\Backup\Backups;
use Illuminate\Console\Command;

/** The scheduled pass: makes the backups that have come due. Run every few minutes by the scheduler. */
class RunBackups extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Make the scheduled database backups that are due, and apply the retention rules';

    public function handle(): int
    {
        $r = (new Backups)->runScheduled(Backups::now());
        $this->line(json_encode($r));

        return $r['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
