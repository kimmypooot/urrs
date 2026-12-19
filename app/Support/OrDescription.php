<?php

namespace App\Support;

/**
 * The text of a receipt line ("Description"). Stored with tidy whitespace and
 * manual line breaks (one per line, none blank); too long is refused, never cut.
 */
final class OrDescription
{
    /** Characters allowed in one description; a manual line break counts as one. */
    public const MAX = 100;

    /** Characters allowed in a fee's default: on a 613-series code it leaves room for the longest copy count, " (9999 copies)". */
    public static function maxDefault(string $code): int
    {
        return str_starts_with(trim($code), '613') ? self::MAX - 14 : self::MAX;
    }

    public static function normalize(string $raw): string
    {
        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $raw)) as $line) {
            $line = preg_replace('/[ \t]+/', ' ', trim($line));
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /** A trailing "(2 copies)" on a description. */
    private const COPY_SUFFIX = '/\s*\(\d+ cop(?:y|ies)\)$/i';

    /**
     * The description without a trailing copy count, so "CERTIFICATION FEE (1 copy)" and "(3 copies)" read as one line on a summary.
     * Display and grouping only; stored data is untouched. A description that is only a copy count is kept as it is.
     */
    public static function withoutCopies(string $desc): string
    {
        $stripped = trim(preg_replace(self::COPY_SUFFIX, '', $desc) ?? '');

        return $stripped !== '' ? $stripped : trim($desc);
    }

    /** A message for the person when the description is too long, else null. */
    public static function refusal(string $raw, int $lineNo): ?string
    {
        $len = mb_strlen(self::normalize($raw));

        return $len <= self::MAX
            ? null
            : "Line item {$lineNo}: Description is {$len} characters. The maximum is ".self::MAX.'. Please shorten it by '.($len - self::MAX).' character(s).';
    }

    /** Printed lines are capped per line item; longer text ends in an ellipsis. */
    public const MAX_LINES = 3;

    /** Longest PDF description line, in mm: the column ends well clear of the amounts. */
    public const PDF_WIDTH_MM = 40.0;

    /** The LX-300 prints in fixed-width cells, so there a character count is the physical measure. */
    public const ESCP_MAX_CHARS = 14;

    /**
     * The text to print for a line: its description (or nature when empty).
     * The "(N copies)" suffix is shown only for 613-series codes.
     */
    public static function forPrint(object $item): string
    {
        $desc = trim((string) (($item->descript ?? '') !== '' ? $item->descript : $item->nature));
        if ($desc !== '' && ! str_starts_with(trim((string) $item->code), '613')) {
            $desc = preg_replace('/\s*\(\d+ cop(?:y|ies)\)$/i', '', $desc);
        }

        return $desc;
    }

    /** Manual line breaks are kept; each is a boundary, and wrapping applies inside each. */
    private static function segments(string $stored): array
    {
        $segs = array_values(array_filter(array_map('trim', explode("\n", str_replace(["\r\n", "\r"], "\n", $stored))), fn ($s) => $s !== ''));

        return $segs ?: [''];
    }

    /** Wrapped to a width in millimetres, measured with the PDF engine's own font metrics. */
    public static function wrapPdf(string $stored, SimplePdf $pdf, float $maxW = self::PDF_WIDTH_MM): array
    {
        $lines = [];
        foreach (self::segments($stored) as $seg) {
            array_push($lines, ...$pdf->wrapText($seg, $maxW));
        }

        return self::cap($lines);
    }

    /** Wrapped to a number of characters, for the dot-matrix printer. */
    public static function wrapChars(string $stored, int $maxChars = self::ESCP_MAX_CHARS): array
    {
        $lines = [];
        foreach (self::segments($stored) as $seg) {
            array_push($lines, ...self::wordWrap($seg, $maxChars));
        }

        return self::cap($lines);
    }

    private static function wordWrap(string $s, int $n): array
    {
        $lines = [];
        $cur = '';
        foreach (preg_split('/\s+/', $s, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            while (mb_strlen($word) > $n) { // a single word wider than the line
                if ($cur !== '') {
                    $lines[] = $cur;
                    $cur = '';
                }
                $lines[] = mb_substr($word, 0, $n);
                $word = mb_substr($word, $n);
            }
            $try = $cur === '' ? $word : $cur.' '.$word;
            if (mb_strlen($try) <= $n) {
                $cur = $try;
            } else {
                if ($cur !== '') {
                    $lines[] = $cur;
                }
                $cur = $word;
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }

        return $lines ?: [''];
    }

    private static function cap(array $lines): array
    {
        if (count($lines) <= self::MAX_LINES) {
            return $lines;
        }
        $kept = array_slice($lines, 0, self::MAX_LINES);
        $last = $kept[self::MAX_LINES - 1];
        $kept[self::MAX_LINES - 1] = rtrim(mb_substr($last, 0, max(0, mb_strlen($last) - 1))).'…';

        return $kept;
    }

    /** How many ruled rows fit between the first item row and the total. */
    public static function availableRows(float $yFirst, float $yTotal, float $yStep): int
    {
        return $yStep <= 0 ? 0 : max(0, (int) floor(($yTotal - $yFirst) / $yStep));
    }
}
