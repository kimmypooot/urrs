<?php

namespace App\Services\Reports;

use App\Models\AuditEntry;
use App\Support\OfficeScope;
use Illuminate\Support\Facades\DB;

/**
 * Daily Collection Accountability Report: what the system recorded per fund for
 * a date against what the cashier physically counted. The system side is read
 * from the receipts; the count comes from the form and is recomputed here, so
 * a saved report never depends on the browser's arithmetic.
 */
final class Dcar
{
    /** Peso value of each bill or coin, keyed by the column that stores its quantity. */
    public const DENOMS = [
        'qty_1000' => 1000, 'qty_500' => 500, 'qty_200' => 200,
        'qty_100' => 100, 'qty_50' => 50, 'qty_20' => 20,
        'qty_10' => 10, 'qty_5' => 5, 'qty_1' => 1,
    ];

    private const NON_CASH = ['check', 'mo', 'eft', 'lddap'];

    /**
     * The system side per fund. OR numbers and the count include cancelled
     * receipts (the numbers were used); the recorded amount does not.
     *
     * @return list<array{fund_no:string,fund_desc:string,or_from:string,or_to:string,or_count:int,total_recorded:float}>
     */
    public static function summary(string $date): array
    {
        return OfficeScope::table('or_headers as h')
            ->leftJoin('funds as f', 'f.fund_no', '=', 'h.fund_no')
            ->where('h.or_date', $date)->where('h.is_deleted', 0)
            ->groupBy('h.fund_no')->orderBy('h.fund_no')
            ->selectRaw('h.fund_no, COALESCE(MAX(f.fund_desc), MAX(h.fund_desc)) AS fund_desc, MIN(h.or_no) AS or_from, MAX(h.or_no) AS or_to,
                COUNT(*) AS or_count, COALESCE(SUM(CASE WHEN h.is_cancelled = 0 THEN h.total ELSE 0 END), 0) AS total_recorded')
            ->get()
            ->map(fn ($r) => [
                'fund_no' => (string) $r->fund_no, 'fund_desc' => (string) $r->fund_desc,
                'or_from' => (string) $r->or_from, 'or_to' => (string) $r->or_to,
                'or_count' => (int) $r->or_count, 'total_recorded' => (float) $r->total_recorded,
            ])->all();
    }

    /** BALANCED within a centavo, otherwise OVER or SHORT with the difference. */
    public static function status(float $variance): array
    {
        $variance = round($variance, 2);

        return abs($variance) < 0.005 ? [0.0, 'BALANCED'] : [$variance, $variance > 0 ? 'OVER' : 'SHORT'];
    }

    /**
     * @param  array  $counts  per fund number: qty_*, {check,mo,eft,lddap}_{count,amount}
     * @return array{funds:list<array>,report:array}
     */
    public static function compute(string $date, array $counts, ?string $remarks = null): array
    {
        $funds = [];
        $grandRecorded = $grandCounted = 0.0;

        foreach (self::summary($date) as $system) {
            $in = $counts[$system['fund_no']] ?? [];   // lookup by string works for int-coerced keys too
            $fund = ['fund_no' => $system['fund_no'], 'fund_desc' => $system['fund_desc']];

            $cash = 0.0;
            foreach (self::DENOMS as $column => $value) {
                $fund[$column] = max(0, (int) ($in[$column] ?? 0));
                $cash += $fund[$column] * $value;
            }

            $nonCash = 0.0;
            foreach (self::NON_CASH as $kind) {
                $fund["{$kind}_count"] = max(0, (int) ($in["{$kind}_count"] ?? 0));
                $fund["{$kind}_amount"] = round(max(0.0, (float) ($in["{$kind}_amount"] ?? 0)), 2);
                $nonCash += $fund["{$kind}_amount"];
            }

            $counted = $cash + $nonCash;
            [$variance, $status] = self::status($counted - $system['total_recorded']);
            $grandRecorded += $system['total_recorded'];
            $grandCounted += $counted;

            $funds[] = $fund + [
                'total_cash' => round($cash, 2), 'total_noncash' => round($nonCash, 2), 'total_counted' => round($counted, 2),
                'sys_or_from' => $system['or_from'], 'sys_or_to' => $system['or_to'], 'sys_or_count' => $system['or_count'],
                'sys_recorded' => round($system['total_recorded'], 2), 'variance' => $variance, 'status' => $status,
            ];
        }

        [$grandVariance, $grandStatus] = self::status($grandCounted - $grandRecorded);

        return ['funds' => $funds, 'report' => [
            'grand_recorded' => round($grandRecorded, 2), 'grand_counted' => round($grandCounted, 2),
            'grand_variance' => $grandVariance, 'grand_status' => $grandStatus,
            'remarks' => trim((string) $remarks) ?: null,
        ]];
    }

    /** The saved header for a date, or null. */
    public static function saved(string $date): ?object
    {
        return OfficeScope::table('dcar_reports')->where('collection_date', $date)->first();
    }

    /** Saved counts keyed by fund number. */
    public static function savedCounts(string $date): array
    {
        return OfficeScope::table('dcar_fund_counts')->where('collection_date', $date)->get()
            ->mapWithKeys(fn ($r) => [(string) $r->fund_no => (array) $r])->all();
    }

    /** Create or replace the report for a date, and say so in the audit trail. Returns 'created' or 'updated'. */
    public static function save(string $date, array $computed, string $by): string
    {
        $report = $computed['report'];

        $action = DB::transaction(function () use ($date, $computed, $report, $by) {
            $existing = self::saved($date);
            if ($existing) {
                OfficeScope::table('dcar_reports')->where('id', $existing->id)->update($report + ['updated_by' => $by]);
            } else {
                OfficeScope::table('dcar_reports')->insert($report + ['collection_date' => $date, 'prepared_by' => $by, 'office_id' => OfficeScope::ownerId()]);
            }

            OfficeScope::table('dcar_fund_counts')->where('collection_date', $date)->delete();
            foreach ($computed['funds'] as $fund) {
                OfficeScope::table('dcar_fund_counts')->insert($fund + ['collection_date' => $date, 'office_id' => OfficeScope::ownerId()]);
            }

            return $existing ? 'updated' : 'created';
        });

        AuditEntry::record("dcar_{$action}", null, null, null, null, $by, sprintf(
            'DCAR %s for %s — %d fund(s), %s, Counted ₱%s vs Recorded ₱%s (variance ₱%s)',
            $action, date('M j, Y', strtotime($date)), count($computed['funds']), $report['grand_status'],
            number_format($report['grand_counted'], 2), number_format($report['grand_recorded'], 2), number_format($report['grand_variance'], 2)
        ));

        return $action;
    }
}
