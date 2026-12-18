<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * The backup calendar and file names. Pure date logic: no database, no files,
 * and the current time is always passed in, so any date can be tested.
 *
 * Reporting periods are those of FinancialPeriod (App\Support\FinancialPeriod). Each
 * ends on the 20th of a month, except the last of the year, which runs from
 * Nov 21 to Dec 31. No period ends on Dec 20, and Dec 31 is the one date that
 * is both a period end and a month end.
 */
final class BackupSchedule
{
    public const REPORTING = 'reporting_period';

    public const MONTH_END = 'month_end';

    public const MANUAL = 'manual';

    public const DAILY = 'daily';

    /** @return list<array{trigger:string,cutoff:string}> sorted by date */
    public static function eventsForYear(int $year): array
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $last = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $m)))->format('t');
            $out[] = ['trigger' => self::REPORTING, 'cutoff' => sprintf('%04d-%02d-%02d', $year, $m, $m === 12 ? 31 : 20)];
            $out[] = ['trigger' => self::MONTH_END, 'cutoff' => sprintf('%04d-%02d-%02d', $year, $m, $last)];
        }

        return $out;
    }

    /** @return list<string> the triggers that fall on a date */
    public static function triggersOn(string $cutoff): array
    {
        $year = (int) substr($cutoff, 0, 4);
        $out = [];
        foreach (self::eventsForYear($year) as $e) {
            if ($e['cutoff'] === $cutoff) {
                $out[] = $e['trigger'];
            }
        }

        return $out;
    }

    public static function isValidDueTime(string $t): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $t);
    }

    public static function dueMoment(string $cutoff, string $dueTime, DateTimeZone $tz): DateTimeImmutable
    {
        return new DateTimeImmutable($cutoff.' '.$dueTime.':00', $tz);
    }

    /**
     * Every event from $startDate that has become due by $now, oldest first.
     * The list never depends on the task having run at the exact moment.
     *
     * @return list<array{trigger:string,cutoff:string,scheduled_at:DateTimeImmutable,event_key:string}>
     */
    public static function dueEvents(string $startDate, DateTimeImmutable $now, string $dueTime): array
    {
        $out = [];
        for ($y = (int) substr($startDate, 0, 4); $y <= (int) $now->format('Y'); $y++) {
            foreach (self::eventsForYear($y) as $e) {
                if ($e['cutoff'] < $startDate) {
                    continue;
                }
                $at = self::dueMoment($e['cutoff'], $dueTime, $now->getTimezone());
                if ($at <= $now) {
                    $out[] = $e + ['scheduled_at' => $at, 'event_key' => self::eventKey($e['trigger'], $e['cutoff'])];
                }
            }
        }

        return $out;
    }

    /** @return list<array{trigger:string,cutoff:string,scheduled_at:DateTimeImmutable}> */
    public static function upcoming(DateTimeImmutable $now, string $dueTime, int $count): array
    {
        $out = [];
        for ($y = (int) $now->format('Y'); count($out) < $count; $y++) {
            foreach (self::eventsForYear($y) as $e) {
                $at = self::dueMoment($e['cutoff'], $dueTime, $now->getTimezone());
                if ($at > $now && count($out) < $count) {
                    $out[] = $e + ['scheduled_at' => $at];
                }
            }
        }

        return $out;
    }

    /**
     * The one daily backup that should exist by $now: today's once its time has
     * passed, otherwise yesterday's. Days the server was off are not made up
     * afterwards, because each would be an identical copy under an old date.
     * Null before $startAt, the moment daily backups were switched on or retimed.
     *
     * @return array{trigger:string,cutoff:string,scheduled_at:DateTimeImmutable,event_key:string}|null
     */
    public static function latestDaily(string $startAt, DateTimeImmutable $now, string $time): ?array
    {
        if ($startAt === '') {
            return null;
        }
        try {
            $start = new DateTimeImmutable($startAt, $now->getTimezone());
        } catch (Exception $e) {
            return null;
        }
        $at = self::dueMoment($now->format('Y-m-d'), $time, $now->getTimezone());
        if ($at > $now) {
            $at = $at->modify('-1 day');
        }
        if ($at < $start) {
            return null;
        }
        $cutoff = $at->format('Y-m-d');

        return ['trigger' => self::DAILY, 'cutoff' => $cutoff, 'scheduled_at' => $at, 'event_key' => self::eventKey(self::DAILY, $cutoff)];
    }

    /** @return array{trigger:string,cutoff:string,scheduled_at:DateTimeImmutable} */
    public static function nextDaily(DateTimeImmutable $now, string $time): array
    {
        $at = self::dueMoment($now->format('Y-m-d'), $time, $now->getTimezone());
        if ($at <= $now) {
            $at = $at->modify('+1 day');
        }

        return ['trigger' => self::DAILY, 'cutoff' => $at->format('Y-m-d'), 'scheduled_at' => $at];
    }

    public static function eventKey(string $trigger, string $cutoff): string
    {
        return $trigger.':'.$cutoff;
    }

    /**
     * Full-SQL-Backup-as-of-Nov-20-2026.sql, named for the cutoff, not the day
     * the task ran. Dec 31 carries both triggers and so needs a suffix on each.
     * $copy is above 1 only when an unrelated file already has the name.
     */
    public static function filename(string $cutoff, string $trigger, bool $gz, ?string $manualTime = null, int $copy = 1): string
    {
        $date = (new DateTimeImmutable($cutoff))->format('M-d-Y');
        $name = 'Full-SQL-Backup-as-of-'.$date;

        if ($trigger === self::MANUAL) {
            $name .= '-Manual-'.($manualTime ?? '000000');
        } elseif ($trigger === self::DAILY) {
            $name .= '-Daily';
        } elseif (count(self::triggersOn($cutoff)) > 1) {
            $name .= $trigger === self::REPORTING ? '-Reporting-Period' : '-Month-End';
        }
        if ($copy > 1) {
            $name .= '-r'.$copy;
        }

        return $name.($gz ? '.sql.gz' : '.sql');
    }

    public static function isSafeFilename(string $name): bool
    {
        return (bool) preg_match(
            '/^Full-SQL-Backup-as-of-[A-Z][a-z]{2}-\d{2}-\d{4}(-Reporting-Period|-Month-End|-Daily|-Manual-\d{6})?(-r\d{1,4})?\.sql(\.gz)?$/D',
            $name
        );
    }

    public static function triggerLabel(string $trigger): string
    {
        return [self::REPORTING => 'Reporting period', self::MONTH_END => 'Month end', self::DAILY => 'Daily', self::MANUAL => 'Manual'][$trigger] ?? $trigger;
    }
}
