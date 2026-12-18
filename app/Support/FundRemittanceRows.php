<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Report lines for the Training and CFAG pages of the Fund Remittance Report.
 *
 * Input: one row per account code and description from
 * FundRemittanceModel::linesByDescription().
 *
 * Each line is labelled with the Description entered when the OR was issued
 * (or_items.descript), e.g. "Orientation-Workshop on the 2025 ORA OHRA
 * (November 18-19, 2026)" rather than the fee's Picker Label "2025 ORA OHRA".
 * Only a line with no description falls back: to the Picker Label (the
 * preset fee's Short Description, preset_fees.shrt_desc), else to the account
 * description. A valid description is never replaced by either.
 *
 * Training (consolidate): rows with the same label AND rate are one line of
 * the report, across codes, as the Picker Label rule of v2.33.0 did:
 *
 *   - Same label = same text once capitals and spacing are ignored
 *     ("SDC  TRACK 1" and "sdc track 1"). Any other difference keeps the rows
 *     apart: "SDC TRACK 1" and "SDC TRACK 1 & 2" are two lines, and so are
 *     two receipts of one fee whose descriptions differ.
 *   - A description and a Picker Label that read the same are the same line,
 *     so older receipts without a description join the line their fee's
 *     label names.
 *   - Same rate = the same preset fee amount. One label at two rates is two
 *     lines, so every line has one RATE and its participant count.
 *   - A row with neither a description nor a Picker Label is never merged.
 *     Its label is the account description, which many codes share (every
 *     622-01-x reads "SEMINAR FEES-..."), so merging on it would combine
 *     different trainings.
 *
 * CFAG (perCode): never merged across codes, as before; within a code, rows
 * with the same label and rate are one line.
 *
 * Common to both:
 *   - Amounts are added in whole centavos from the database's DECIMAL text,
 *     never from floats or formatted figures.
 *   - Participants follow the report's existing rule, total / rate rounded,
 *     applied to the merged total, exactly as it already is to the several
 *     receipts of one code.
 */
final class FundRemittanceRows
{
    /** The text two labels are compared by: capitals and spacing ignored. */
    public static function labelKey(string $label): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', ' ', trim($label)), 'UTF-8');
    }

    /** DECIMAL text ("1234.5", "-0.25", "88500.00") to whole centavos, exactly. */
    public static function cents(string|int|float $amount): int
    {
        $s = trim((string) $amount);
        if (! preg_match('/^(-?)(\d*)(?:\.(\d*))?$/', $s, $m)) {
            throw new InvalidArgumentException("Not an amount: $s");
        }
        $frac = substr(str_pad($m[3] ?? '', 3, '0'), 0, 3);   // third digit only to round
        $c = (int) ($m[2] === '' ? '0' : $m[2]) * 100 + intdiv((int) $frac, 10) + ((int) $frac[2] >= 5 ? 1 : 0);

        return $m[1] === '-' ? -$c : $c;
    }

    public static function money(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $c = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($c, 100), $c % 100);
    }

    /** Participants by the report's rule; null when there is no rate to divide by. */
    public static function participants(int $totalCents, int $rateCents): ?int
    {
        if ($rateCents <= 0) {
            return null;
        }
        $n = (int) round($totalCents / $rateCents);

        return $n > 0 ? $n : null;
    }

    /**
     * The label a row prints under, and where it came from:
     * 'description' (typed on the receipt), 'picker' (Picker Label, only when
     * there is no description) or 'account' (neither).
     *
     * @return array{0:string,1:string}
     */
    public static function labelOf(array $r): array
    {
        $descr = trim((string) ($r['descr'] ?? ''));
        $picker = trim((string) ($r['picker_label'] ?? ''));
        if ($descr !== '') {
            return [$descr, 'description'];
        }
        if ($picker !== '') {
            return [$picker, 'picker'];
        }

        return [(string) $r['fallback_label'], 'account'];
    }

    /**
     * Training: one line per label and rate, across codes (see the class note).
     *
     * @param  array<int,array{code:string,descr?:?string,picker_label:?string,fallback_label:string,total_amount:string|int|float,rate:string|int|float}>  $rows
     * @return array<int,array{code:string,codes:array<int,string>,label:string,label_source:string,
     *               total_amount:string,rate:string,participants:?int}>
     */
    public static function consolidate(array $rows): array
    {
        // Label AND rate: one label at two rates is two lines. A row with only
        // an account description is keyed by its code and never merged.
        return self::merge($rows, fn (array $r, string $label, string $source, int $rate): string => $source === 'account' ? 'C:'.$r['code'] : 'L:'.self::labelKey($label).'|'.$rate);
    }

    /**
     * CFAG: one line per code, label and rate; never across codes.
     *
     * @return array<int,array{code:string,codes:array<int,string>,label:string,label_source:string,
     *               total_amount:string,rate:string,participants:?int}>
     */
    public static function perCode(array $rows): array
    {
        return self::merge($rows, fn (array $r, string $label, string $source, int $rate): string => $r['code'].'|'.self::labelKey($label).'|'.$rate);
    }

    /** Adds rows sharing a key, in whole centavos, in the order keys first appear. */
    private static function merge(array $rows, callable $keyOf): array
    {
        $out = [];
        foreach ($rows as $r) {
            [$label, $source] = self::labelOf($r);
            $rate = self::cents($r['rate'] ?? '0');
            $key = $keyOf($r, $label, $source, $rate);

            if (! isset($out[$key])) {
                $out[$key] = [
                    'code' => (string) $r['code'],
                    'codes' => [],
                    'label' => $label,
                    'label_source' => $source,
                    'cents' => 0,
                    'rate' => $rate,
                ];
            }
            if (! in_array((string) $r['code'], $out[$key]['codes'], true)) {
                $out[$key]['codes'][] = (string) $r['code'];
            }
            $out[$key]['cents'] += self::cents($r['total_amount']);
        }

        $result = [];
        foreach ($out as $o) {
            $result[] = [
                'code' => $o['code'],
                'codes' => $o['codes'],
                'label' => $o['label'],
                'label_source' => $o['label_source'],
                'total_amount' => self::money($o['cents']),
                'rate' => self::money($o['rate']),
                'participants' => self::participants($o['cents'], $o['rate']),
            ];
        }

        return $result;
    }
}
