<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use InvalidArgumentException;

/**
 * LegacyImportRules — how one legacy receipt becomes a URRS receipt, and
 * whether it may (v2.41.0, Legacy Data Import). Pure: no database, no files.
 *
 * The legacy tables have exactly the layout the Legacy System Export writes
 * (LegacyExportService::ORREC_FIELDS / ORDET_FIELDS), so the mapping is that
 * export run backwards: ORNO -> or_no, ORDATE -> or_date, AGENCY, PAYOR,
 * FUND_NO / FUNDDESC, TOTAL, TRANSTYP 1/2/3 -> Cash/Check/Money Order,
 * CHKBANK/CHKNO/CHKDATE, MONO/MODATE, COLOFF, CANCEL; ORDET CODE, NATURE,
 * DESCRIPT, AMOUNT, CANCEL. What the legacy form stores that the export never
 * writes is handled here:
 *   - blank padding rows (the form saves all ten rows): dropped;
 *   - rows of description only (no code, no amount): joined to the line they
 *     continue, with a line break;
 *   - an amount with no account code: imported under UNCLASSIFIED_CODE
 *     (decision of 2026-11-19), never under a guessed code.
 *
 * Every receipt ends in one category:
 *   eligible  imported when the batch is imported;
 *   review    an administrator decides, receipt by receipt: import or skip;
 *   excluded  by policy (deleted in the legacy table, before the Import
 *             Starting Date, after the cutoff, already imported);
 *   rejected  cannot be stored as it is (no OR number or date, an unknown
 *             fund or payment mode, a missing check or money order date, a
 *             number inside the active OR range).
 */
final class LegacyImportRules
{
    public const UNCLASSIFIED_CODE = 'UNCLASSIFIED';

    public const UNCLASSIFIED_NATURE = 'UNCLASSIFIED (NO ACCOUNT CODE IN THE LEGACY RECORD)';

    public const DESCRIPT_MAX = 120;     // or_items.descript

    /** The Import Starting Date a new batch opens with. Only a first value: the administrator may choose any date. */
    public const START_DATE_INITIAL = '2018-01-01';

    /** code => [category, label, may it be imported if the administrator says so] */
    public const REASONS = [
        'deleted' => ['excluded', 'Deleted in the legacy table', false],
        'before_start' => ['excluded', 'Dated before the Import Starting Date', false],
        'after_cutoff' => ['excluded', 'Dated after the Legacy Cutoff Date: a URRS receipt the export sent to the legacy system', false],
        'already_imported' => ['excluded', 'Already imported by an earlier batch', false],
        'no_or_no' => ['rejected', 'No OR number', false],
        'bad_date' => ['rejected', 'No valid OR date', false],
        'bad_value' => ['rejected', 'A value could not be read', false],
        'repeated_in_file' => ['rejected', 'The OR number appears more than once in the same header file', false],
        'unknown_fund' => ['rejected', 'The fund has no URRS fund in the mapping', false],
        'bad_payment_mode' => ['rejected', 'Unknown payment mode (TRANSTYP)', false],
        'payment_date_missing' => ['rejected', 'Check or money order without its date (URRS requires it)', false],
        'negative_amount' => ['rejected', 'A negative amount', false],
        'in_active_range' => ['rejected', 'The OR number is inside the active OR number range', false],
        'in_urrs' => ['review', 'The OR number is already in URRS', false],
        'repeated_differs' => ['review', 'In both header files, with differences (the current file is used)', true],
        'total_mismatch' => ['review', 'The receipt total differs from its lines', true],
        'description_cut' => ['review', 'A joined description is longer than 120 characters and would be cut', true],
        'no_lines' => ['review', 'No detail lines', true],
        'payment_details_blank' => ['review', 'Check bank or number, or money order number, is blank', true],
        'code_not_in_urrs' => ['review', 'An account code is not in URRS for its fund (kept as it is)', true],
        'line_mismatch' => ['review', 'A line carries another date or fund than its receipt', true],
        'in_urrs_range' => ['review', 'The OR number is inside an inactive URRS OR number range', true],
    ];

    /**
     * Plain-language help for each review reason, shown where the
     * administrator decides: a short title, what it means, and what to check
     * before choosing Import or Skip.
     */
    public const GUIDE = [
        'in_urrs' => ['Already in URRS',
            'URRS already has a receipt with this OR number. The receipt in URRS is kept as it is, so this legacy copy can only be skipped.',
            'Nothing to check: choose Skip. Open the receipt in URRS if you want to compare.'],
        'repeated_differs' => ['Two different copies in the old system',
            'The old system kept this receipt twice (in its current file and in its archive), and the two copies differ. The copy from the current file is the one that would be imported.',
            'Open the lines and compare with the paper receipt or the old system\'s report. Import if the details shown are right.'],
        'total_mismatch' => ['Total does not match its lines',
            'The receipt total is not equal to the sum of its lines. Both figures would be imported exactly as they are.',
            'Compare the total and the lines with the paper receipt or the old system\'s report.'],
        'description_cut' => ['Description too long',
            'A line\'s description is longer than the 120 characters URRS can hold. The end of the text would be cut; the amounts are not affected.',
            'Open the lines to see where the text is cut.'],
        'no_lines' => ['No lines',
            'The receipt has a total but no lines (no account code and no amount). Imported, it would show in receipt lists but in no account code.',
            'Check the old system or the paper receipt for what was collected.'],
        'payment_details_blank' => ['Check or money order details missing',
            'The receipt was paid by check or money order, but the bank, check number or money order number is blank.',
            'Import keeps the amount and leaves the missing detail blank.'],
        'code_not_in_urrs' => ['Account code not in URRS',
            'A line uses an account code that URRS does not list for this fund. The code would be kept exactly as written.',
            'Check the code. If it is right, you may add it in Account Codes later.'],
        'line_mismatch' => ['A line has another date or fund',
            'A line carries a different date or fund than its receipt. The receipt\'s own date and fund would be used.',
            'Open the lines and compare with the paper receipt.'],
        'in_urrs_range' => ['Number inside an old URRS OR range',
            'The OR number falls inside an OR number range that was registered in URRS but is no longer active. URRS has no receipt with this number.',
            'Make sure this number was issued by the old system, not by URRS.'],
    ];

    /**
     * The usual choice for a review reason, shown as a hint ("Usually:
     * Import"), or null for no hint. The administrator still decides each
     * receipt; nothing is decided automatically.
     */
    public static function suggestion(string $reason): ?string
    {
        // TODO(user): return 'import', 'skip' or null for each review reason.
        return $reason === 'in_urrs' ? 'skip' : null;
    }

    /** Informational flags: they do not change the category. */
    public const NOTES = [
        'unclassified' => 'An amount without an account code is imported under '.self::UNCLASSIFIED_CODE,
        'merged_text' => 'Description-only rows were joined to their line',
        'in_both' => 'In both header files, identical',
    ];

    /** The converted header: URRS column names, text as UTF-8. */
    public static function header(array $raw): array
    {
        $v = [];
        $problems = [];
        foreach (LegacyExportService::ORREC_FIELDS as [$name, $type, , $dec]) {
            [$val, $p] = DbfReader::decode($type, (string) ($raw[$name] ?? ''), $dec);
            $v[$name] = $val;
            if ($p !== null) {
                $problems[] = "$name: $p";
            }
        }

        return [
            'or_no' => (string) $v['ORNO'],
            'or_date' => $v['ORDATE'],
            'agency' => (string) $v['AGENCY'],
            'payor' => (string) $v['PAYOR'],
            'fund_no' => (string) $v['FUND_NO'],
            'fund_desc' => (string) $v['FUNDDESC'],
            'total' => $v['TOTAL'] === null ? 0.0 : round((float) $v['TOTAL'], 2),
            'trans_type' => $v['TRANSTYP'] === null ? null : (int) $v['TRANSTYP'],
            'chk_bank' => (string) $v['CHKBANK'],
            'chk_no' => (string) $v['CHKNO'],
            'chk_date' => $v['CHKDATE'],
            'mo_no' => (string) $v['MONO'],
            'mo_date' => $v['MODATE'],
            'col_off' => (string) $v['COLOFF'],
            'cancelled' => (bool) $v['CANCEL'],
            'problems' => $problems,
        ];
    }

    /** One ORDET row, converted. */
    public static function line(array $raw): array
    {
        $v = [];
        $problems = [];
        foreach (LegacyExportService::ORDET_FIELDS as [$name, $type, , $dec]) {
            [$val, $p] = DbfReader::decode($type, (string) ($raw[$name] ?? ''), $dec);
            $v[$name] = $val;
            if ($p !== null) {
                $problems[] = "$name: $p";
            }
        }

        return [
            'or_date' => $v['ORDATE'],
            'fund_no' => (string) $v['FUND_NO'],
            'code' => (string) $v['CODE'],
            'nature' => (string) $v['NATURE'],
            'descript' => (string) $v['DESCRIPT'],
            'amount' => $v['AMOUNT'] === null ? 0.0 : round((float) $v['AMOUNT'], 2),
            'cancelled' => (bool) $v['CANCEL'],
            'problems' => $problems,
        ];
    }

    /**
     * The receipt's lines as URRS will store them.
     *
     * @param  array  $lines  converted ORDET rows of one OR number, in file order
     * @return array{lines:array, padding:int, merged:int, unclassified:int, cut:bool, problems:array}
     */
    public static function buildLines(array $lines): array
    {
        $out = [];
        $pending = [];
        $padding = 0;
        $merged = 0;
        $uncl = 0;
        $problems = [];
        foreach ($lines as $l) {
            foreach ($l['problems'] as $p) {
                $problems[] = $p;
            }
            $code = trim($l['code']);
            $nat = trim($l['nature']);
            $des = trim($l['descript']);
            $amt = (float) $l['amount'];
            if ($code === '' && $nat === '' && $des === '' && $amt == 0.0) {
                $padding++;

                continue;
            }
            if ($code === '' && $amt == 0.0) {                       // description only: continues a line
                $merged++;
                $text = trim($nat.' '.$des);
                if ($out) {
                    $out[count($out) - 1]['descript_full'] = self::join($out[count($out) - 1]['descript_full'], $text);
                } else {
                    $pending[] = $text;
                }

                continue;
            }
            $u = $code === '';
            if ($u) {
                $uncl++;
            }
            $full = $des;
            if ($pending) {
                $full = self::join(implode("\n", $pending), $des);
                $pending = [];
            }
            $out[] = [
                'code' => $u ? self::UNCLASSIFIED_CODE : $code,
                'nature' => $u ? ($nat !== '' ? $nat : self::UNCLASSIFIED_NATURE) : $nat,
                'descript_full' => $full,
                'amount' => round($amt, 2),
                'cancelled' => $l['cancelled'],
                'unclassified' => $u,
                'or_date' => $l['or_date'],
                'fund_no' => $l['fund_no'],
            ];
        }
        if ($pending && $out) {
            $out[0]['descript_full'] = self::join(implode("\n", $pending), $out[0]['descript_full']);
        }
        $cut = false;
        foreach ($out as &$o) {
            $o['descript'] = mb_substr($o['descript_full'], 0, self::DESCRIPT_MAX);
            if (mb_strlen($o['descript_full']) > self::DESCRIPT_MAX) {
                $cut = true;
            }
            if ($o['descript_full'] === $o['descript']) {
                unset($o['descript_full']);
            }
        }
        unset($o);

        return ['lines' => $out, 'padding' => $padding, 'merged' => $merged, 'unclassified' => $uncl, 'cut' => $cut, 'problems' => $problems];
    }

    private static function join(string $a, string $b): string
    {
        return trim($a === '' ? $b : ($b === '' ? $a : $a."\n".$b));
    }

    /**
     * Sort one receipt.
     *
     * @param  array  $h  header()
     * @param  array  $built  buildLines()
     * @param  array  $ctx  cutoff (Y-m-d), start (Y-m-d, the Import Starting Date; null for none), deleted (bool), fund_map (legacy => URRS fund or null),
     *                      codes ("fund|code" => true), existing (or_no => URRS facts or null),
     *                      ranges ([start, end, active] ...), repeated ('' | 'identical' | 'differs' | 'in_file')
     * @return array{category:string, reasons:string[], notes:string[], can_import:bool}
     */
    public static function classify(array $h, array $built, array $ctx): array
    {
        $r = [];
        $notes = [];
        $or = $h['or_no'];
        if (! empty($ctx['deleted'])) {
            $r[] = 'deleted';
        }
        if ($or === '') {
            $r[] = 'no_or_no';
        }
        if ($h['or_date'] === null) {
            $r[] = 'bad_date';
        } elseif (($ctx['start'] ?? null) !== null && $h['or_date'] < $ctx['start']) {
            $r[] = 'before_start';
        } elseif ($h['or_date'] > $ctx['cutoff']) {
            $r[] = 'after_cutoff';
        }
        if ($h['problems'] || $built['problems']) {
            $r[] = 'bad_value';
        }
        if (($ctx['repeated'] ?? '') === 'in_file') {
            $r[] = 'repeated_in_file';
        }
        if (($ctx['repeated'] ?? '') === 'differs') {
            $r[] = 'repeated_differs';
        }
        if (($ctx['repeated'] ?? '') === 'identical') {
            $notes[] = 'in_both';
        }
        if (($ctx['fund_map'][$h['fund_no']] ?? null) === null) {
            $r[] = 'unknown_fund';
        }
        if (! in_array($h['trans_type'], [1, 2, 3], true)) {
            $r[] = 'bad_payment_mode';
        }
        if (($h['trans_type'] === 2 && $h['chk_date'] === null) || ($h['trans_type'] === 3 && $h['mo_date'] === null)) {
            $r[] = 'payment_date_missing';
        }
        if (($h['trans_type'] === 2 && ($h['chk_bank'] === '' || $h['chk_no'] === '')) || ($h['trans_type'] === 3 && $h['mo_no'] === '')) {
            $r[] = 'payment_details_blank';
        }
        if ($h['total'] < 0 || array_filter($built['lines'], fn ($l) => $l['amount'] < 0)) {
            $r[] = 'negative_amount';
        }

        $ex = $ctx['existing'][$or] ?? null;
        if ($ex !== null) {
            if (! empty($ex['imported_fp']) && $ex['imported_fp'] === ($ctx['fingerprint'] ?? '')) {
                $r[] = 'already_imported';
            } else {
                $r[] = 'in_urrs';
            }
        } elseif ($or !== '' && ctype_digit($or)) {
            foreach ($ctx['ranges'] ?? [] as [$start, $end, $active]) {
                $end = ($end === null || $end === '') ? str_repeat('9', strlen($start)) : $end;
                if (strlen($or) === strlen($start) && $or >= $start && $or <= $end) {
                    $r[] = $active ? 'in_active_range' : 'in_urrs_range';
                    break;
                }
            }
        }
        if (! $built['lines']) {
            $r[] = 'no_lines';
        } elseif (abs(round(array_sum(array_column($built['lines'], 'amount')) - $h['total'], 2)) >= 0.005) {
            $r[] = 'total_mismatch';
        }
        if ($built['cut']) {
            $r[] = 'description_cut';
        }
        $mapped = $ctx['fund_map'][$h['fund_no']] ?? null;
        foreach ($built['lines'] as $l) {
            if (! $l['unclassified'] && $mapped !== null && empty($ctx['codes'][$mapped.'|'.$l['code']])) {
                $r[] = 'code_not_in_urrs';
                break;
            }
        }
        foreach ($built['lines'] as $l) {
            if ($l['or_date'] !== $h['or_date'] || $l['fund_no'] !== $h['fund_no']) {
                $r[] = 'line_mismatch';
                break;
            }
        }
        if ($built['unclassified']) {
            $notes[] = 'unclassified';
        }
        if ($built['merged']) {
            $notes[] = 'merged_text';
        }

        $r = array_values(array_unique($r));
        $cat = 'eligible';
        foreach (['excluded', 'rejected', 'review'] as $c) {
            if (array_filter($r, fn ($x) => self::REASONS[$x][0] === $c)) {
                $cat = $c;
                break;
            }
        }
        $can = $cat === 'eligible' || ($cat === 'review' && ! array_filter($r, fn ($x) => self::REASONS[$x][0] === 'review' && ! self::REASONS[$x][2]));

        return ['category' => $cat, 'reasons' => $r, 'notes' => $notes, 'can_import' => $can];
    }

    /**
     * The Import Starting Date as the administrator sent it: a real calendar
     * date (Y-m-d) or a refusal that says what to do. Any date is allowed;
     * nothing is corrected or replaced.
     */
    public static function startDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException('Nothing was validated: choose the Import Starting Date, the first OR date to import.');
        }
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new InvalidArgumentException('Nothing was validated: the Import Starting Date is not a real date. Choose it again.');
        }

        return $value;
    }

    /** Would this receipt be eligible with any earlier Import Starting Date? (classify() of it) */
    public static function eligibleButForStart(array $cls): bool
    {
        return $cls['category'] === 'eligible' || $cls['reasons'] === ['before_start'];
    }

    /**
     * A stable fingerprint of the source receipt: its header record and its
     * real lines (padding excluded), each as the trimmed field values joined
     * by \x1F, exactly as stored in the legacy files.
     */
    public static function fingerprint(string $rawHeader, array $rawLines): string
    {
        return hash('sha256', $rawHeader."\x1E".implode("\x1E", $rawLines));
    }

    /** Label for a reason or note code. */
    public static function label(string $code): string
    {
        return self::REASONS[$code][1] ?? self::NOTES[$code] ?? $code;
    }
}
