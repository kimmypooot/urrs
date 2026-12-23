<?php

namespace App\Console\Commands;

use App\Services\Backup\RestoreGate;
use Illuminate\Console\Command;

/** For the ICT administrator, after repairing on the server a database a restore left unfinished. */
class UnblockRestore extends Command
{
    protected $signature = 'restore:unblock {--force : Do not ask}';

    protected $description = 'Open URRS again after a restore that did not finish, once the database is whole';

    public function handle(): int
    {
        if (! RestoreGate::unfinished()) {
            $this->info('No unfinished restore: URRS is open.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('The last restore did not finish. Is the database whole again?')) {
            return self::FAILURE;
        }
        RestoreGate::clear();
        $this->info('URRS is open again.');

        return self::SUCCESS;
    }
}
