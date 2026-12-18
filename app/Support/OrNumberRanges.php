<?php

namespace App\Support;

// app/services/OrNumberRanges.php

/**
 * The OR numbers named in the Certification of the Detailed Collection Report.
 *
 * The certification used to print the lowest and highest OR number of the
 * period as one range ("Official Receipt Nos. 11905256 - 11924307 inclusive"),
 * which says every number between them was issued in the period. A period
 * can skip numbers: receipts that were cancelled or deleted (both left out of
 * the report), receipts dated in another period, or a second OR booklet. So the
 * certification now names exactly the OR numbers on the report, grouped into
 * runs of consecutive numbers:
 *
 *   11905256 - 11905258, 11906001 - 11906002, and 11924307
 *
 * Rules:
 *   - Input: the OR numbers of the receipts the report lists, one per receipt.
 *     Nothing is added for a number merely because it lies in a configured OR
 *     range or between two listed numbers.
 *   - Numbers are compared as numbers (by value, leading zeros ignored), and
 *     two are consecutive when the second is the first plus one. Each run is
 *     printed with the numbers exactly as they appear on the receipts.
 *   - A number given twice is printed once and returned in 'duplicates', so
 *     the caller can see it instead of it being hidden. (or_headers.or_no is
 *     UNIQUE, so the report should never produce one.)
 *   - A number that is not all digits cannot be part of a run; it is printed
 *     on its own, after the numeric ones, and listed in 'non_numeric'.
 *     A blank one cannot be printed; it is left out and counted in 'blank'.
 *
 * Pure: no database, no PDF. Tested in tests/OrNumberRangesTest.php.
 */
final class OrNumberRanges
{
    /** Longest digit string compared as an integer (VARCHAR(10) in the schema). */
    private const MAX_DIGITS = 18;

    /**
     * @param  array<int,string|int>  $orNos  the receipts' OR numbers
     * @return array{ranges: array<int,array{0:string,1:string}>, count:int,
     *               duplicates: array<int,string>, non_numeric: array<int,string>, blank:int}
     *         ranges: [first, last] of each run in order; first === last for an
     *         isolated number. count: distinct OR numbers covered.
     */
    public static function group(array $orNos): array
    {
        $numeric = [];   // value => spelling as first seen
        $other = [];   // spelling => true
        $dupes = [];
        $blank = 0;

        foreach ($orNos as $raw) {
            $no = trim((string) $raw);
            if ($no === '') {
                $blank++;

                continue;
            }

            $digits = ctype_digit($no) ? (ltrim($no, '0') === '' ? '0' : ltrim($no, '0')) : null;
            if ($digits !== null && strlen($digits) <= self::MAX_DIGITS) {
                $v = (int) $digits;
                if (isset($numeric[$v])) {
                    $dupes[] = $no;

                    continue;
                }
                $numeric[$v] = $no;
            } else {
                if (isset($other[$no])) {
                    $dupes[] = $no;

                    continue;
                }
                $other[$no] = true;
            }
        }

        ksort($numeric, SORT_NUMERIC);
        $ranges = [];
        $prev = null;
        foreach ($numeric as $v => $no) {
            if ($prev !== null && $v === $prev + 1) {
                $ranges[count($ranges) - 1][1] = $no;   // extends the current run
            } else {
                $ranges[] = [$no, $no];                 // a gap: a new run starts
            }
            $prev = $v;
        }

        $nonNumeric = array_keys($other);
        sort($nonNumeric, SORT_STRING);
        foreach ($nonNumeric as $no) {
            $ranges[] = [(string) $no, (string) $no];
        }

        return [
            'ranges' => $ranges,
            'count' => count($numeric) + count($nonNumeric),
            'duplicates' => array_values(array_unique($dupes)),
            'non_numeric' => array_map('strval', $nonNumeric),
            'blank' => $blank,
        ];
    }

    /** One run as printed: "11905256 - 11905258", or the number alone. */
    public static function rangeText(array $range): string
    {
        return $range[0] === $range[1] ? $range[0] : $range[0].' - '.$range[1];
    }

    /**
     * The OR-number clause of the certification as words for wrapping. Each
     * run (with its comma) is one unbreakable piece, so a line never ends
     * between "11905256 -" and "11905258".
     *
     *   one run:        which Official Receipt Nos. A - B inclusive were actually issued by me in acknowledgement
     *                   (the wording printed before this change, unchanged)
     *   one number:     which Official Receipt No. A was actually issued by me in acknowledgement
     *   several:        which Official Receipt Nos. A - B, C, and D - E were actually issued by me in acknowledgement
     *
     * Empty when there is no OR number: there is then nothing to certify by
     * number, and the caller must not print a range.
     *
     * @param  array<int,array{0:string,1:string}>  $ranges  from group()
     * @return array<int,string>
     */
    public static function clauseWords(array $ranges): array
    {
        $n = count($ranges);
        if ($n === 0) {
            return [];
        }

        $tail = ['were', 'actually', 'issued', 'by', 'me', 'in', 'acknowledgement'];
        if ($n === 1 && $ranges[0][0] === $ranges[0][1]) {
            return array_merge(['which', 'Official', 'Receipt', 'No.', $ranges[0][0], 'was'], array_slice($tail, 1));
        }
        if ($n === 1) {
            return array_merge(['which', 'Official', 'Receipt', 'Nos.', self::rangeText($ranges[0]), 'inclusive'], $tail);
        }

        $words = ['which', 'Official', 'Receipt', 'Nos.'];
        foreach ($ranges as $i => $r) {
            if ($i === $n - 1) {
                $words[] = 'and';
                $words[] = self::rangeText($r);
            } else {
                // "A, B, and C"; two runs read "A and B".
                $words[] = self::rangeText($r).($n > 2 ? ',' : '');
            }
        }

        return array_merge($words, $tail);
    }

    /** The clause as one line of text (screen, tests, logs). */
    public static function clause(array $ranges): string
    {
        return implode(' ', self::clauseWords($ranges));
    }

    /**
     * Lines of at most $maxW (in the caller's units, as measured by $width),
     * breaking only between words. A word wider than a line has a line of its
     * own; it is never cut or dropped.
     *
     * @param  array<int,string>  $words
     * @param  callable(string):float  $width
     * @return array<int,string>
     */
    public static function wrap(array $words, float $maxW, callable $width): array
    {
        $lines = [];
        $cur = '';
        foreach ($words as $w) {
            $try = $cur === '' ? $w : $cur.' '.$w;
            if ($cur !== '' && $width($try) > $maxW) {
                $lines[] = $cur;
                $cur = $w;
            } else {
                $cur = $try;
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }

        return $lines;
    }
}
