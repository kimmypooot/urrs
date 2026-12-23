<?php

namespace App\Support;

use App\Models\OrHeader;
use App\Services\LostReceipts;

/**
 * Arithmetic on OR numbers. They are zero-padded digit strings ("0001",
 * "11924001") compared as numbers; anything else compares as text and cannot
 * be counted on.
 */
final class OrNumberRange
{
    /** Longest run of used numbers skipped when looking for a free one. */
    private const MAX_SKIP = 100000;

    public static function cmp(string $a, string $b): int
    {
        if (ctype_digit($a) && ctype_digit($b)) {
            [$a, $b] = [ltrim($a, '0'), ltrim($b, '0')];

            return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
        }

        return strcmp($a, $b);
    }

    /** Whether two ranges share a number; a blank end means the range has no upper limit. */
    public static function overlaps(string $startA, ?string $endA, string $startB, ?string $endB): bool
    {
        $open = fn (?string $end) => $end === null || trim($end) === '';

        return ($open($endB) || self::cmp(trim($startA), trim($endB)) <= 0) && ($open($endA) || self::cmp(trim($startB), trim($endA)) <= 0);
    }

    public static function inRange(string $no, string $start, ?string $end): bool
    {
        [$no, $start] = [trim($no), trim($start)];
        if ($no === '' || $start === '' || self::cmp($no, $start) < 0) {
            return false;
        }

        return $end === null || trim($end) === '' || self::cmp($no, trim($end)) <= 0;
    }

    /** The number as a range starting at $start writes it ("9" is "0009" in a range from "0001"); null when either is not all digits. */
    public static function asWritten(string $no, string $start): ?string
    {
        if (! ctype_digit($no) || ! ctype_digit($start)) {
            return null;
        }
        $digits = ltrim($no, '0') ?: '0';

        return strlen($start) > 1 && $start[0] === '0' ? str_pad($digits, strlen($start), '0', STR_PAD_LEFT) : $digits;
    }

    /** Where to start looking: the counter, never below the range start; null when it is already past the end. */
    public static function startPoint(string $current, string $start, ?string $end): ?string
    {
        [$current, $start] = [trim($current), trim($start)];
        if ($current === '' || self::cmp($current, $start) < 0) {
            $current = $start;
        }

        return $end !== null && trim($end) !== '' && self::cmp($current, trim($end)) > 0 ? null : $current;
    }

    /** The next number, keeping the zero padding; null when the number is not all digits. */
    public static function increment(string $no): ?string
    {
        if (! ctype_digit($no)) {
            return null;
        }
        $next = (string) ((int) $no + 1);

        return strlen($no) > 1 && $no[0] === '0' ? str_pad($next, strlen($no), '0', STR_PAD_LEFT) : $next;
    }

    /** The first number from $from (inclusive) that is on no receipt, not held for a lost one (LostReceipts) and not past $end. */
    public static function nextFree(string $from, ?string $end): ?string
    {
        $current = $from;
        $held = LostReceipts::held(OfficeScope::ownerId());
        for ($i = 0; $i < self::MAX_SKIP; $i++) {
            if ($end !== null && $end !== '' && self::cmp($current, $end) > 0) {
                return null;
            }
            if (! isset($held[$current]) && ! OrHeader::ofOffice(OfficeScope::ownerId())->where('or_no', $current)->exists()) {
                return $current;
            }
            if (($current = self::increment($current)) === null) {
                return null;
            }
        }

        return null;
    }
}
