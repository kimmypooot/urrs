<?php

namespace App\Console\Commands;

use App\Services\Backup\Backups;
use App\Services\Backup\RestoreGate;
use Illuminate\Console\Command;

/** The scheduled pass: makes the backups that have come due. Run every few minutes by the scheduler. */
class RunBackups extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Make the scheduled database backups that are due, and apply the retention rules';

    public function handle(): int
    {
        // Never a copy of a database that is being replaced, nor a restore into one that is being copied.
        if (RestoreGate::enter() !== null) {
            RestoreGate::leave();
            $this->line('Skipped: a restore is running or did not finish.');

            return self::SUCCESS;
        }
        try {
            $r = (new Backups)->runScheduled(Backups::now());
        } finally {
            RestoreGate::leave();
        }
        $this->line(json_encode($r));

        return $r['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
