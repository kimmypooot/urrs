<?php

namespace App\Services;

/**
 * The single authoritative calculation behind the Summary Report on Collections
 * and Deposits.
 *
 * Before v2.18.0 the report printed a cumulative "Running Balance"
 * (running collections − running deposits). That value was wrong in two ways at
 * once: it carried a single day's discrepancy forward onto every later row, so
 * balanced days appeared unbalanced, and its sign was inverted — an over-deposit
 * of 700 printed as −700.00.
 *
 * The variance now belongs to the day that caused it:
 *
 *     Daily Deposit Variance  = amount deposited that day − collections that day
 *     Overall Deposit Variance = total deposits − total collections
 *
 *     positive → over-deposit      negative → under-deposit / shortage
 *     zero     → balanced
 *
 * Both are the same subtraction at different scopes, so the daily variances must
 * always sum to the overall variance; reconciles() asserts exactly that.
 *
 * The screen, the PDF and the CSV all read these values rather than each
 * deriving their own, which is what allowed them to disagree before.
 */
final class DepositVariance
{
    public const BALANCED = 'balanced';

    public const OVER = 'over';

    public const UNDER = 'under';

    /** Half a centavo: money compared below this is equal. */
    public const EPSILON = 0.005;

    /** Daily Deposit Variance. Deposits first: over-deposit is positive. */
    public static function variance(float $collections, float $deposits): float
    {
        return round($deposits - $collections, 2);
    }

    public static function status(float $variance): string
    {
        if (abs($variance) < self::EPSILON) {
            return self::BALANCED;
        }

        return $variance > 0 ? self::OVER : self::UNDER;
    }

    /**
     * One wording for every output. A day with no deposit at all is still a
     * shortage, but saying so plainly is more useful to a reviewer than a bare
     * "under-deposit" when nothing was recorded yet.
     */
    public static function statusLabel(string $status, bool $hasDeposits = true): string
    {
        return match ($status) {
            self::BALANCED => 'Balanced',
            self::OVER => 'Over-Deposit',
            self::UNDER => $hasDeposits ? 'Under-Deposit' : 'Under-Deposit (none recorded)',
            default => 'Under-Deposit',
        };
    }

    /** Money as it appears in report prose: 1,060.00 with the currency prefix. */
    public static function money(float $n, string $currency = '₱'): string
    {
        return $currency.number_format(abs($n), 2);
    }

    /**
     * An explanation only ever comes from what a user actually recorded against
     * the deposit; the report never infers a reason for a variance.
     *
     * Deposit remarks were stored through Controller::sanitize(), which
     * HTML-encodes at input, so "Tom & Jerry" is held as "Tom &amp; Jerry".
     * Reading that back unchanged printed "&amp;" in the PDF and CSV and
     * double-encoded it on screen. Decoding here is the exact inverse of what
     * sanitize() did, and every output escapes for its own medium afterwards.
     */
    public static function explanation(array $deposits): string
    {
        $notes = [];
        foreach ($deposits as $d) {
            $note = trim(htmlspecialchars_decode((string) ($d['remarks'] ?? ''), ENT_QUOTES));
            if ($note !== '' && ! in_array($note, $notes, true)) {
                $notes[] = $note;
            }
        }

        return implode('; ', $notes);
    }

    /**
     * The one explanation a report row carries: the day's own remark first, then
     * any deposit notes it does not already repeat. Line breaks collapse to a
     * space because this feeds single-line outputs (a CSV cell, a sentence in
     * the REMARKS block); the multi-line text is kept in the day-level field.
     *
     * @param  array  $deposits  rows carrying 'remarks'
     */
    public static function joinExplanation(string $dayRemark, array $deposits): string
    {
        $flat = static fn (string $t): string => trim((string) preg_replace('/\s*\R\s*/u', ' ', $t));

        $parts = [];
        $day = $flat($dayRemark);
        if ($day !== '') {
            $parts[] = $day;
        }

        foreach ($deposits as $d) {
            $note = $flat(htmlspecialchars_decode((string) ($d['remarks'] ?? ''), ENT_QUOTES));
            if ($note !== '' && ! in_array($note, $parts, true)) {
                $parts[] = $note;
            }
        }

        return implode('; ', $parts);
    }

    /**
     * One audit-friendly sentence for a day that needs explaining. States the
     * date (and the office, when they are listed apart), the type, the amount, and both figures it was computed from.
     */
    public static function remarkText(array $row, string $currency = '₱', string $dash = '—'): string
    {
        $variance = (float) $row['daily_variance'];
        $type = $variance > 0 ? 'Over-deposit' : 'Under-deposit/shortage';
        $date = date('m/d/Y', strtotime((string) $row['collection_date'])).(($row['office'] ?? '') === '' ? '' : " ({$row['office']})");

        $text = sprintf(
            '%s %s %s of %s. Amount deposited was %s against total collections of %s.',
            $date, $dash, $type,
            self::money($variance, $currency),
            self::money((float) $row['total_deposits'], $currency),
            self::money((float) $row['total_collections'], $currency)
        );

        if (empty($row['deposits'])) {
            $text .= ' No deposit was recorded for this collection date.';
        }
        $explanation = trim((string) ($row['explanation'] ?? ''));
        if ($explanation !== '') {
            $text .= ' Explanation: '.$explanation;
        }

        return $text;
    }

    /**
     * The REMARKS block printed under the table.
     *
     * Only days that need explaining are listed — listing balanced days would
     * bury the exceptions. The closing note is never omitted, so a reviewer can
     * tell "evaluated, nothing found" from "not evaluated".
     *
     * @param  array  $rows  rows carrying daily_variance, as enriched by DepositModel
     * @return array{lines: array<int,string>, note: string, has_variance: bool}
     */
    public static function remarks(array $rows, string $currency = '₱', string $dash = '—'): array
    {
        $lines = [];
        foreach ($rows as $row) {
            if (self::status((float) $row['daily_variance']) !== self::BALANCED) {
                $lines[] = self::remarkText($row, $currency, $dash);
            }
        }

        return [
            'lines' => $lines,
            'has_variance' => $lines !== [],
            'note' => $lines === []
                ? 'All recorded daily collections were deposited in full based on the '
                  .'transactions reflected in this report. No daily deposit variance was identified.'
                : 'No other daily deposit variance was identified for the remaining '
                  .'transactions covered by this report.',
        ];
    }

    /**
     * Proves the rows and the totals tell the same story: the daily variances
     * must add up to the overall variance. A mismatch means rows were dropped
     * from the table or from the totals, which is exactly the class of error a
     * COA reviewer cannot be expected to catch by hand.
     *
     * @return array{passed:bool, daily_sum:float, overall:float, difference:float}
     */
    public static function reconciles(array $rows, float $totalCollections, float $totalDeposits): array
    {
        $dailySum = 0.0;
        foreach ($rows as $row) {
            $dailySum += (float) $row['daily_variance'];
        }
        $dailySum = round($dailySum, 2);
        $overall = self::variance($totalCollections, $totalDeposits);

        return [
            'passed' => abs($dailySum - $overall) < self::EPSILON,
            'daily_sum' => $dailySum,
            'overall' => $overall,
            'difference' => round($dailySum - $overall, 2),
        ];
    }

    /** Signed display value: +700.00 / −250.00 / 0.00 (no currency prefix). */
    public static function signed(float $variance, string $zero = '0.00'): string
    {
        if (abs($variance) < self::EPSILON) {
            return $zero;
        }

        return ($variance > 0 ? '+' : '-').number_format(abs($variance), 2);
    }
}
