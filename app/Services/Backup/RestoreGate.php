<?php

namespace App\Services\Backup;

use App\Exceptions\RestoreRefused;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Keeps everyone out while the database is being replaced. Every request holds a shared lock on one
 * file until it is answered; a restore takes the same lock for itself, so it waits for whoever is
 * still saving and nobody starts meanwhile. The operating system drops the lock when the process
 * ends, however it ends, so a crash cannot leave URRS locked by it.
 *
 * Kept in files because the restore replaces the database. A restore cut off while it was replacing
 * tables leaves the REPLACING mark: only the backup pages open until the database is whole again.
 */
final class RestoreGate
{
    public const RESTORING = 'restoring';

    public const UNFINISHED = 'unfinished';

    public const REPLACING = 'replacing';

    private const WAITING = 'waiting';

    /** Seconds a restore waits for the requests already being answered. */
    public static int $wait = 20;

    /** @var resource|null */
    private static $held = null;

    /** One folder per database, so another installation or a test on this server is not affected. */
    public static function dir(): string
    {
        $dir = storage_path('app/private/restore/'.preg_replace('/[^A-Za-z0-9_-]/', '_', DB::connection()->getDatabaseName()));
        File::ensureDirectoryExists($dir, 0700);

        return $dir;
    }

    public static function lockFile(): string
    {
        return self::dir().'/gate.lock';
    }

    /** Takes a place among the ones working. Null when URRS is open, else RESTORING or UNFINISHED. */
    public static function enter(): ?string
    {
        self::leave();
        $h = @fopen(self::lockFile(), 'c');
        if ($h === false) {
            // URRS stays usable; it is the restore that refuses to run without the lock.
            Log::error('The restore lock file cannot be opened: '.self::lockFile());

            return null;
        }
        if (! flock($h, LOCK_SH | LOCK_NB)) {
            fclose($h);

            return self::RESTORING;
        }
        [$phase, $since] = self::phase();
        if ($phase === self::WAITING && $since > time() - self::$wait - 5) {
            fclose($h);

            return self::RESTORING;
        }
        self::$held = $h;

        return $phase === self::REPLACING ? self::UNFINISHED : null;
    }

    public static function leave(): void
    {
        if (self::$held !== null) {
            flock(self::$held, LOCK_UN);
            fclose(self::$held);
            self::$held = null;
        }
    }

    /** Whether a restore was cut off, so the database may be half replaced. */
    public static function unfinished(): bool
    {
        return self::phase()[0] === self::REPLACING;
    }

    public static function mark(string $phase): void
    {
        if (file_put_contents(self::dir().'/phase', $phase.'|'.time()) === false) {
            throw new RestoreRefused('URRS cannot write in its restore folder ('.self::dir().'), so nothing was restored.');
        }
    }

    /** Keeps which tables there are before any is dropped, then marks the database as being replaced. */
    public static function startReplacing(): void
    {
        $file = self::dir().'/tables.json';
        if (file_put_contents($file, json_encode(self::knownTables())) === false) {
            throw new RestoreRefused('URRS cannot write in its restore folder ('.self::dir().'), so nothing was restored.');
        }
        self::mark(self::REPLACING);
    }

    /** The tables a backup may fill: those there are and, while a restore is unfinished, those there were before it. @return list<string> */
    public static function knownTables(): array
    {
        $before = self::unfinished() ? json_decode((string) @file_get_contents(self::dir().'/tables.json'), true) : null;

        return array_values(array_unique([...SqlDump::tables(), ...(is_array($before) ? $before : [])]));
    }

    public static function clear(): void
    {
        File::delete(self::dir().'/phase');
    }

    /**
     * Runs $work with nobody else in URRS.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function exclusively(Closure $work): mixed
    {
        self::leave();
        $h = @fopen(self::lockFile(), 'c') ?: throw new RestoreRefused('URRS cannot open its restore lock file, so nothing was restored.');
        $unfinished = self::unfinished();
        // From here on newcomers are turned away, so the wait is only for those already inside.
        self::mark(self::WAITING);
        try {
            for ($until = microtime(true) + self::$wait; ! ($locked = flock($h, LOCK_EX | LOCK_NB)) && microtime(true) < $until;) {
                usleep(200_000);
            }
        } finally {
            $unfinished ? self::mark(self::REPLACING) : self::clear();
        }
        if (! $locked) {
            fclose($h);

            throw new RestoreRefused('Someone is still working in URRS, or a backup is being made. Nothing was restored. Try again in a moment.');
        }

        try {
            return $work();
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
    }

    /** @return array{0: ?string, 1: int} */
    private static function phase(): array
    {
        $file = self::dir().'/phase';
        [$phase, $since] = explode('|', is_file($file) ? (string) @file_get_contents($file) : '') + [1 => '0'];

        return [$phase ?: null, (int) $since];
    }
}
