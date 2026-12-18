<?php

namespace App\Services;

use App\Support\FinancialPeriod;
use App\Support\OfficeScope;

/**
 * The figures on the dashboard. A collection is a receipt that is neither
 * deleted nor cancelled, counted by its lines, as in the reports.
 */
final class DashboardFigures
{
    /** @return array<string, mixed> */
    public static function for(string $today): array
    {
        $period = FinancialPeriod::of($today);
        $lines = fn () => OfficeScope::table('or_items as i')->join('or_headers as h', 'h.id', '=', 'i.header_id')->where('h.is_deleted', 0)->where('h.is_cancelled', 0);

        $days = $lines()->where('h.or_date', '<=', $today)->groupBy('h.or_date')->orderByDesc('h.or_date')->limit(14)
            ->selectRaw('h.or_date as date, SUM(i.amount) as total, COUNT(DISTINCT h.id) as receipts')->get()->reverse()->values();

        $todayRow = $days->firstWhere('date', $today);
        $before = $days->where('date', '<', $today)->last();

        $inPeriod = fn () => $lines()->whereBetween('h.or_date', [$period['from'], $period['to']]);
        $funds = $inPeriod()->groupBy('h.fund_no', 'h.fund_desc')->orderBy('h.fund_no')->selectRaw('h.fund_no, h.fund_desc, SUM(i.amount) as total')->get();

        return [
            'today' => [
                'date' => $today,
                'total' => round((float) ($todayRow->total ?? 0), 2),
                'receipts' => (int) ($todayRow->receipts ?? 0),
                'cancelled' => OfficeScope::table('or_headers')->where('is_deleted', 0)->where('is_cancelled', 1)->whereDate('or_date', $today)->count(),
                'previous' => $before ? ['date' => $before->date, 'total' => round((float) $before->total, 2)] : null,
            ],
            'period' => $period + [
                'total' => round((float) $inPeriod()->sum('i.amount'), 2),
                'receipts' => (int) $inPeriod()->distinct()->count('h.id'),
            ],
            'trend' => $days->map(fn ($d) => ['date' => $d->date, 'total' => round((float) $d->total, 2), 'receipts' => (int) $d->receipts])->all(),
            'funds' => $funds->map(fn ($f) => ['fund_no' => $f->fund_no, 'name' => $f->fund_desc, 'total' => round((float) $f->total, 2)])->all(),
            'recent' => OfficeScope::table('or_headers')->where('is_deleted', 0)->orderByDesc('or_date')->orderByDesc('id')->limit(8)
                ->get(['id', 'or_no', 'or_date', 'payor', 'fund_no', 'total', 'is_cancelled'])
                ->map(fn ($r) => ['id' => $r->id, 'or_no' => $r->or_no, 'date' => $r->or_date, 'payor' => $r->payor, 'fund_no' => $r->fund_no, 'total' => (float) $r->total, 'cancelled' => (bool) $r->is_cancelled])->all(),
        ];
    }
}
