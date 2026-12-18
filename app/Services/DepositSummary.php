<?php

namespace App\Services;

use App\Support\OfficeScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Collections against deposits, per fund and collection date: what was collected (receipts
 * not cancelled or deleted), what was deposited, the variance, and the remark kept for the day.
 * The screen, the PDF and the CSV all read this, so they cannot disagree.
 */
final class DepositSummary
{
    /**
     * @return list<array{fund_no:string,fund_desc:string,rows:list<array>,subtotals:array,remarks:array,reconciliation:array}>
     */
    public static function byFund(string $from, string $to, string $fundNo = ''): array
    {
        $collections = self::collections($from, $to, $fundNo);
        $deposits = self::deposits($from, $to, $fundNo);
        $dayRemarks = OfficeScope::table('collection_remarks')->whereBetween('collection_date', [$from, $to])->where('remarks', '<>', '')
            ->when($fundNo !== '', fn ($q) => $q->where('fund_no', $fundNo))->get()
            ->mapWithKeys(fn ($r) => [$r->fund_no.'|'.$r->collection_date => (string) $r->remarks])->all();

        $depositMap = [];
        foreach ($deposits as $d) {
            $depositMap[$d['fund_no'].'|'.$d['collection_date']][] = $d;
        }
        $colMap = [];
        $fundDesc = [];
        foreach ($collections as $c) {
            $colMap[$c['fund_no'].'|'.$c['collection_date']] = $c;
            $fundDesc[$c['fund_no']] = $c['fund_desc'];
        }
        // A fund with deposits but no receipts in the period still needs its name.
        $missing = array_diff(array_unique(array_column($deposits, 'fund_no')), array_keys($fundDesc));
        if ($missing) {
            $fundDesc += DB::table('funds')->whereIn('fund_no', $missing)->pluck('fund_desc', 'fund_no')->all();
        }

        $keys = array_keys($colMap + $depositMap);
        usort($keys, static function (string $a, string $b): int {
            return explode('|', $a, 2) <=> explode('|', $b, 2);
        });

        $byFund = [];
        foreach ($keys as $key) {
            [$fn, $date] = explode('|', $key, 2);
            $fn = (string) $fn;
            $c = $colMap[$key] ?? null;
            $dep = $depositMap[$key] ?? [];
            $totalCol = $c ? round((float) $c['total_collections'], 2) : 0.0;
            $totalDep = round(array_sum(array_column($dep, 'amount')), 2);
            $variance = DepositVariance::variance($totalCol, $totalDep);

            $byFund[$fn] ??= ['fund_no' => $fn, 'fund_desc' => $fundDesc[$fn] ?? $fn, 'rows' => []];
            $byFund[$fn]['rows'][] = [
                'collection_date' => $date,
                'or_count' => (int) ($c['or_count'] ?? 0),
                'or_range_display' => (string) ($c['or_range_display'] ?? ''),
                'total_collections' => $totalCol,
                'total_deposits' => $totalDep,
                'daily_variance' => $variance,
                'status' => DepositVariance::status($variance),
                'has_deposits' => $dep !== [],
                'remark' => $dayRemarks[$key] ?? '',
                'explanation' => DepositVariance::joinExplanation($dayRemarks[$key] ?? '', $dep),
                'deposits' => $dep,
            ];
        }

        foreach ($byFund as &$fund) {
            $fund['subtotals'] = self::totals($fund['rows']);
            $fund['remarks'] = DepositVariance::remarks($fund['rows']);
            $fund['reconciliation'] = DepositVariance::reconciles($fund['rows'], $fund['subtotals']['total_collections'], $fund['subtotals']['total_deposits']);
            if (! $fund['reconciliation']['passed']) {
                Log::error('Collections and Deposits: daily variances do not sum to the overall variance', ['fund' => $fund['fund_no'], 'from' => $from, 'to' => $to] + $fund['reconciliation']);
            }
        }
        unset($fund);

        return array_values($byFund);
    }

    /** Grand totals over any set of day rows. */
    public static function totals(array $rows): array
    {
        $col = round(array_sum(array_column($rows, 'total_collections')), 2);
        $dep = round(array_sum(array_column($rows, 'total_deposits')), 2);
        $variance = DepositVariance::variance($col, $dep);

        return ['total_collections' => $col, 'total_deposits' => $dep, 'overall_variance' => $variance, 'status' => DepositVariance::status($variance)];
    }

    /** Remarks on days that have neither a collection nor a deposit, so they would not show on any row. */
    public static function remarkOnly(string $from, string $to, string $fundNo, array $byFund): array
    {
        $present = [];
        foreach ($byFund as $fund) {
            foreach ($fund['rows'] as $row) {
                $present[$fund['fund_no'].'|'.$row['collection_date']] = true;
            }
        }

        return OfficeScope::table('collection_remarks as r')->leftJoin('funds as f', 'f.fund_no', '=', 'r.fund_no')
            ->whereBetween('r.collection_date', [$from, $to])->where('r.remarks', '<>', '')
            ->when($fundNo !== '', fn ($q) => $q->where('r.fund_no', $fundNo))
            ->orderBy('r.fund_no')->orderBy('r.collection_date')
            ->get(['r.collection_date', 'r.fund_no', 'f.fund_desc', 'r.remarks'])
            ->filter(fn ($r) => ! isset($present[$r->fund_no.'|'.$r->collection_date]))
            ->map(fn ($r) => ['collection_date' => $r->collection_date, 'fund_no' => $r->fund_no, 'fund_desc' => (string) $r->fund_desc, 'remarks' => (string) $r->remarks])
            ->values()->all();
    }

    /** What was collected on a date (optionally for one fund). */
    public static function collected(string $date, string $fundNo = ''): float
    {
        return (float) OfficeScope::table('or_headers')->where('or_date', $date)->where('is_deleted', 0)->where('is_cancelled', 0)
            ->when($fundNo !== '', fn ($q) => $q->where('fund_no', $fundNo))->sum('total');
    }

    /** What was deposited for a collection date (optionally for one fund). */
    public static function deposited(string $date, string $fundNo = ''): float
    {
        return (float) OfficeScope::table('collection_deposits')->where('collection_date', $date)->where('is_deleted', 0)
            ->when($fundNo !== '', fn ($q) => $q->where('fund_no', $fundNo))->sum('amount');
    }

    /** One line per collection date and fund, with the receipt numbers folded into ranges. */
    private static function collections(string $from, string $to, string $fundNo): array
    {
        $rows = OfficeScope::table('or_headers as oh')->join('funds as f', 'f.fund_no', '=', 'oh.fund_no')
            ->where('oh.is_deleted', 0)->where('oh.is_cancelled', 0)->whereBetween('oh.or_date', [$from, $to])
            ->when($fundNo !== '', fn ($q) => $q->where('oh.fund_no', $fundNo))
            ->groupBy('oh.or_date', 'oh.fund_no', 'f.fund_desc')->orderBy('oh.fund_no')->orderBy('oh.or_date')
            ->selectRaw('oh.or_date AS collection_date, oh.fund_no, f.fund_desc, COUNT(DISTINCT oh.id) AS or_count, SUM(oh.total) AS total_collections, GROUP_CONCAT(oh.or_no ORDER BY CAST(oh.or_no AS UNSIGNED) SEPARATOR \',\') AS or_numbers')
            ->get()->map(fn ($r) => (array) $r)->all();

        foreach ($rows as &$r) {
            $r['fund_no'] = (string) $r['fund_no'];
            $r['or_range_display'] = self::ranges((string) ($r['or_numbers'] ?? ''));
        }

        return $rows;
    }

    /** Deposits in the period, each with its mode label and its extra details (bank, reference…). */
    private static function deposits(string $from, string $to, string $fundNo): array
    {
        $rows = OfficeScope::table('collection_deposits as cd')->join('deposit_modes as dm', 'dm.code', '=', 'cd.mode_code')
            ->where('cd.is_deleted', 0)->whereBetween('cd.collection_date', [$from, $to])
            ->when($fundNo !== '', fn ($q) => $q->where('cd.fund_no', $fundNo))
            ->orderBy('cd.collection_date')->orderBy('cd.deposit_date')->orderBy('cd.id')
            ->get(['cd.id', 'cd.collection_date', 'cd.fund_no', 'cd.deposit_date', 'cd.mode_code', 'cd.amount', 'cd.remarks', 'dm.label as mode_label'])
            ->map(fn ($r) => (array) $r)->all();
        if (! $rows) {
            return [];
        }

        $meta = [];
        foreach (DB::table('deposit_metadata')->whereIn('deposit_id', array_column($rows, 'id'))->orderBy('id')->get() as $m) {
            // The previous system stored these HTML-encoded; show what was typed.
            $meta[$m->deposit_id][$m->meta_key] = htmlspecialchars_decode((string) $m->meta_value, ENT_QUOTES);
        }
        foreach ($rows as &$r) {
            $r['fund_no'] = (string) $r['fund_no'];
            $r['amount'] = (float) $r['amount'];
            $r['remarks'] = htmlspecialchars_decode((string) $r['remarks'], ENT_QUOTES);
            $r['meta'] = $meta[$r['id']] ?? [];
        }

        return $rows;
    }

    /** "101, 103–105": consecutive numbers folded into ranges; text that is not a number is left as it is. */
    private static function ranges(string $csv): string
    {
        $nums = array_values(array_filter(explode(',', $csv), 'is_numeric'));
        if (! $nums) {
            return $csv;
        }
        sort($nums, SORT_NUMERIC);
        $out = [];
        $start = $end = (int) $nums[0];
        $flush = function () use (&$out, &$start, &$end) {
            $out[] = $start === $end ? "$start" : "$start\u{2013}$end";
        };
        foreach (array_slice($nums, 1) as $n) {
            $n = (int) $n;
            if ($n === $end + 1) {
                $end = $n;
            } else {
                $flush();
                $start = $end = $n;
            }
        }
        $flush();

        return implode(', ', $out);
    }
}
