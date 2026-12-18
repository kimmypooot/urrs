<?php

namespace App\Services\Reports;

use App\Models\AuditEntry;
use App\Support\OfficeScope;
use Illuminate\Support\Facades\DB;

/**
 * Report of Accountability for Accountable Forms: how the official-receipt
 * booklets moved in a period (beginning balance, received, issued, ending
 * balance), and what each fund collected against what was deposited. The
 * remarks and the two signatories are kept per period.
 */
final class Raaf
{
    /** The period's saved remarks and signatories, if any. */
    public static function saved(string $from, string $to): ?object
    {
        return OfficeScope::table('raaf_reports')->where('date_from', $from)->where('date_to', $to)->first();
    }

    /** One row per period: saving it again replaces the earlier choices. Returns the row's id. */
    public static function save(string $from, string $to, ?string $remarks, ?int $directorId, ?int $preparerId, string $by): int
    {
        $values = ['remarks' => $remarks ?: null, 'director_id' => $directorId ?: null, 'preparer_id' => $preparerId ?: null];
        $existing = self::saved($from, $to);

        if ($existing) {
            OfficeScope::table('raaf_reports')->where('id', $existing->id)->update($values);
            $id = (int) $existing->id;
        } else {
            $id = (int) OfficeScope::table('raaf_reports')->insertGetId($values + ['date_from' => $from, 'date_to' => $to, 'created_by' => $by, 'office_id' => OfficeScope::ownerId()]);
        }

        AuditEntry::record('raaf_save', 'raaf_reports', (string) $id, null, ['from' => $from, 'to' => $to, 'director' => $directorId, 'preparer' => $preparerId], $by);

        return $id;
    }

    /** The signatories to choose from, and the one picked for a role (name and designation), or null. */
    public static function signatory(?int $id): ?object
    {
        return $id ? OfficeScope::table('signatories')->where('id', $id)->first(['id', 'signat_name', 'designation']) : null;
    }

    /**
     * One row per receipt-number range with any activity in the period:
     *  - beginning: the numbers still unissued on the first day, for a range received earlier;
     *  - received: the whole range, when it came in during the period;
     *  - issued: how many receipts were issued from it (cancelled ones too, as they used a number), and the lowest and highest;
     *  - ending: the numbers still unissued on the last day.
     * A range with nothing in all four is left out. Numbers are compared as the
     * previous system did, and only all-digit receipt numbers count.
     *
     * @return list<array<string, mixed>>
     */
    public static function booklets(string $from, string $to): array
    {
        $out = [];

        foreach (OfficeScope::table('or_number_ranges')->orderByRaw('received_date IS NULL')->orderBy('received_date')->orderBy('range_start')->get() as $r) {
            $start = $r->range_start;
            $end = $r->range_end;
            $within = fn () => OfficeScope::table('or_headers')->where('is_deleted', 0)->where('or_no', '>=', $start)
                ->when($end, fn ($q) => $q->where('or_no', '<=', $end))->whereRaw("or_no REGEXP '^[0-9]+\$'");

            $issued = $within()->whereBetween('or_date', [$from, $to])->selectRaw('COUNT(*) AS qty, MIN(or_no) AS min_no, MAX(or_no) AS max_no')->first();
            $iss = (int) $issued->qty;

            $rec = ['qty' => 0, 'from' => null, 'to' => null];
            if ($r->received_date && $r->received_date >= $from && $r->received_date <= $to && $r->source === 'receipt') {
                $rec = ['qty' => self::count($start, $end), 'from' => $start, 'to' => $end];
            }

            $beg = ['qty' => 0, 'from' => null, 'to' => null];
            if ($r->received_date && $r->received_date < $from) {
                $beg = self::unissued($start, $end, $within()->where('or_date', '<', $from)->max('or_no'));
            }

            $endBal = ['qty' => 0, 'from' => null, 'to' => null];
            if ($r->received_date && $r->received_date <= $to) {
                $endBal = self::unissued($start, $end, $within()->where('or_date', '<=', $to)->max('or_no'), false);
            }

            if (! $iss && ! $rec['qty'] && ! $beg['qty'] && ! $endBal['qty']) {
                continue;
            }

            $out[] = [
                'range_id' => (int) $r->id,
                'beg_qty' => $beg['qty'], 'beg_from' => $beg['from'], 'beg_to' => $beg['to'],
                'rec_qty' => $rec['qty'], 'rec_from' => $rec['from'], 'rec_to' => $rec['to'],
                'iss_qty' => $iss, 'iss_from' => $issued->min_no, 'iss_to' => $issued->max_no,
                'end_qty' => $endBal['qty'], 'end_from' => $endBal['from'], 'end_to' => $endBal['to'],
            ];
        }

        return $out;
    }

    /**
     * What is left of a range after its highest issued number: from the next number to the range's end.
     * An open-ended range has a "from" and no quantity in the beginning balance (as before) and nothing in the ending.
     *
     * @return array{qty:int,from:?string,to:?string}
     */
    private static function unissued(string $start, ?string $end, ?string $highest, bool $openEndedShows = true): array
    {
        $from = $highest !== null ? self::increment($highest) : $start;

        if ($from !== null && $end && self::gte($end, $from)) {
            return ['qty' => self::count($from, $end), 'from' => $from, 'to' => $end];
        }
        if ($openEndedShows && $from !== null && ! $end) {
            return ['qty' => 0, 'from' => $from, 'to' => null];
        }

        return ['qty' => 0, 'from' => null, 'to' => null];
    }

    /**
     * Collections and deposits per fund (every fund, in fund order) and the totals.
     * Collections leave out cancelled receipts; deposits are those dated in the period, by mode.
     *
     * @return array{rows: list<array<string, mixed>>, total: array<string, float>}
     */
    public static function summary(string $from, string $to): array
    {
        $collected = OfficeScope::table('or_headers')->where('is_deleted', 0)->where('is_cancelled', 0)->whereBetween('or_date', [$from, $to])
            ->groupBy('fund_no')->selectRaw('fund_no, COALESCE(SUM(total), 0) AS amt')->pluck('amt', 'fund_no');

        $deposited = [];
        foreach (OfficeScope::table('collection_deposits')->where('is_deleted', 0)->whereBetween('collection_date', [$from, $to])
            ->groupBy('fund_no', 'mode_code')->selectRaw('fund_no, UPPER(mode_code) AS mode, COALESCE(SUM(amount), 0) AS amt')->get() as $d) {
            $deposited[(string) $d->fund_no][$d->mode] = (float) $d->amt;
        }

        $total = ['total_collections' => 0.0, 'dep_cash' => 0.0, 'dep_check' => 0.0, 'dep_eft' => 0.0, 'dep_lddap' => 0.0, 'dep_total' => 0.0];
        $rows = [];

        foreach (DB::table('funds')->orderBy('fund_no')->get(['fund_no', 'fund_desc']) as $f) {
            $no = (string) $f->fund_no;
            $row = [
                'fund_no' => $no, 'fund_desc' => $f->fund_desc,
                'total_collections' => (float) ($collected[$no] ?? 0),
                'dep_cash' => $deposited[$no]['CASH'] ?? 0.0, 'dep_check' => $deposited[$no]['CHECK'] ?? 0.0,
                'dep_eft' => $deposited[$no]['EFT'] ?? 0.0, 'dep_lddap' => $deposited[$no]['LDDAP'] ?? 0.0,
            ];
            $row['dep_total'] = $row['dep_cash'] + $row['dep_check'] + $row['dep_eft'] + $row['dep_lddap'];
            $rows[] = $row;

            foreach ($total as $k => $v) {
                $total[$k] = $v + $row[$k];
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** Serial numbers from a to b inclusive; 0 when either is not numeric or a is past b. */
    private static function count(string $a, ?string $b): int
    {
        return ($b === null || $b === '' || ! is_numeric($a) || ! is_numeric($b)) ? 0 : max(0, (int) $b - (int) $a + 1);
    }

    /** The next all-digit number, keeping leading zeros; null when it is not all digits. */
    private static function increment(string $no): ?string
    {
        if (! preg_match('/^\d+$/', $no)) {
            return null;
        }
        $next = (string) ((int) $no + 1);

        return strlen($no) > 1 && $no[0] === '0' ? str_pad($next, strlen($no), '0', STR_PAD_LEFT) : $next;
    }

    private static function gte(string $a, string $b): bool
    {
        return is_numeric($a) && is_numeric($b) ? (int) $a >= (int) $b : $a >= $b;
    }
}
