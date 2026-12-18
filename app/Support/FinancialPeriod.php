<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * The reporting period a date falls in. Periods run from the 21st to the 20th,
 * except at the ends of the year: January 1-20 is its own period, and
 * November 21 to December 31 is the last one.
 */
final class FinancialPeriod
{
    /** @return array{from:string,to:string} */
    public static function of(?string $date = null): array
    {
        $d = new DateTimeImmutable($date ?: 'now');
        $year = (int) $d->format('Y');
        $month = (int) $d->format('n');
        $day = (int) $d->format('j');

        if ($month === 1 && $day <= 20) {
            return ['from' => "$year-01-01", 'to' => "$year-01-20"];
        }
        if ($month === 12 || ($month === 11 && $day >= 21)) {
            return ['from' => "$year-11-21", 'to' => "$year-12-31"];
        }

        $start = $day >= 21 ? $month : $month - 1;

        return ['from' => sprintf('%04d-%02d-21', $year, $start), 'to' => sprintf('%04d-%02d-20', $year, $start + 1)];
    }
}
