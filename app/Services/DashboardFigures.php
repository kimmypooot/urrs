<?php

namespace App\Services;

use App\Enums\PaymentMode;
use App\Models\User;
use App\Support\FinancialPeriod;
use App\Support\OfficeScope;
use Illuminate\Support\Facades\DB;

/**
 * The figures on the dashboard, each from the service behind the report its card
 * opens, so the two cannot disagree: collections from Collection Analysis,
 * deposits from Collections & Deposits. Everything follows the office in view.
 */
final class DashboardFigures
{
    /**
     * The cards: today, and the reporting period today falls in.
     *
     * @return array{today:array<string,mixed>,period:array<string,mixed>,deposits:?array<string,mixed>}
     */
    public static function for(string $today, bool $withDeposits = false): array
    {
        $period = FinancialPeriod::of($today);

        return [
            'today' => ['date' => $today] + self::collections($today, $today),
            'period' => $period + self::collections($period['from'], $period['to']),
            'deposits' => $withDeposits ? self::deposits($period['from'], $period['to']) : null,
        ];
    }

    /**
     * The panels under the cards, for the same period.
     *
     * @return array{grain:string,trend:list<array<string,mixed>>,funds:list<array<string,mixed>>,modes:list<array<string,mixed>>,recent:?list<array<string,mixed>>}
     */
    public static function panels(string $today, bool $withReceipts = false): array
    {
        $period = FinancialPeriod::of($today);
        $filters = CollectionAnalysis::filters($period);
        $grain = CollectionAnalysis::grain($period['from'], $period['to']);
        $total = CollectionAnalysis::summary($filters)['amount'];

        $share = fn (string $by, callable $name) => array_map(
            fn (array $r) => ['key' => (string) $r['grp_key'], 'name' => $name($r), 'receipts' => $r['receipts'], 'amount' => $r['amount'], 'share' => $r['share'], 'bar' => $r['bar']],
            CollectionAnalysis::ranked(CollectionAnalysis::breakdown($filters, $by), $total)
        );

        return [
            'grain' => $grain,
            'trend' => array_map(fn (array $t) => ['bucket' => $t['bucket'], 'label' => $t['label'], 'receipts' => $t['receipts'], 'amount' => round($t['amount'], 2)], CollectionAnalysis::trend($filters, $grain)),
            'funds' => $share('fund', fn (array $r) => $r['grp_key'].' — '.$r['grp_name']),
            'modes' => $share('mode', fn (array $r) => PaymentMode::tryFrom((int) $r['grp_key'])?->shortLabel() ?? 'Type '.$r['grp_key']),
            'recent' => $withReceipts ? self::recent() : null,
        ];
    }

    /**
     * Reference counts for whoever manages the collecting officers; no money in them.
     *
     * @return array{accounts:int,offices:int,funds:int,account_codes:int}
     */
    public static function administration(): array
    {
        return [
            'accounts' => User::count(),
            'offices' => DB::table('offices')->where('is_deleted', 0)->where('is_test', 0)->count(),
            'funds' => DB::table('funds')->count(),
            'account_codes' => DB::table('account_codes')->count(),
        ];
    }

    /** @return array{total:float,receipts:int,cancelled:int,average:?float} */
    private static function collections(string $from, string $to): array
    {
        $kpis = CollectionAnalysis::kpis(CollectionAnalysis::summary(CollectionAnalysis::filters(['from' => $from, 'to' => $to])));

        return [
            'total' => $kpis['amount'],
            'receipts' => $kpis['receipts'],
            'cancelled' => OfficeScope::table('or_headers')->where('is_deleted', 0)->where('is_cancelled', 1)->whereBetween('or_date', [$from, $to])->count(),
            'average' => $kpis['avg_per_receipt'],
        ];
    }

    /** @return array{total:float,collected:float,variance:float,status:string} */
    private static function deposits(string $from, string $to): array
    {
        $byFund = DepositSummary::byFund($from, $to);
        $totals = DepositSummary::totals($byFund ? array_merge(...array_column($byFund, 'rows')) : []);

        return ['total' => $totals['total_deposits'], 'collected' => $totals['total_collections'], 'variance' => $totals['overall_variance'], 'status' => $totals['status']];
    }

    /** @return list<array<string,mixed>> */
    private static function recent(): array
    {
        return OfficeScope::table('or_headers')->where('is_deleted', 0)->orderByDesc('or_date')->orderByDesc('id')->limit(8)
            ->get(['id', 'or_no', 'or_date', 'payor', 'fund_no', 'total', 'is_cancelled'])
            ->map(fn ($r) => ['id' => $r->id, 'or_no' => $r->or_no, 'date' => $r->or_date, 'payor' => $r->payor, 'fund_no' => $r->fund_no, 'total' => (float) $r->total, 'cancelled' => (bool) $r->is_cancelled])->all();
    }
}
