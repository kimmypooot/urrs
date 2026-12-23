<?php

namespace App\Services\Reports;

use App\Models\OrHeader;
use App\Support\OfficeScope;

/**
 * Every receipt issued on a date, with its lines, and what was collected.
 * Cancelled receipts are listed (marked) so the day's numbers can be accounted
 * for, but their amounts are not collections and are left out of the total, as
 * in every other report.
 */
final class DailyCollection
{
    /**
     * @return array{receipts: list<array<string, mixed>>, total: float, cancelled: int, remarks: list<array<string, mixed>>, by_office: bool}
     */
    public static function for(string $date): array
    {
        $offices = OfficeScope::labels();
        $receipts = OrHeader::active()->whereDate('or_date', $date)->with(['items' => fn ($q) => $q->orderBy('id')])->orderBy('or_no')->get();

        return [
            'receipts' => $receipts->map(fn (OrHeader $or) => [
                'id' => $or->id,
                'or_no' => $or->or_no,
                'office' => $offices[$or->office_id] ?? '',
                'payor' => $or->payor,
                'fund_no' => $or->fund_no,
                'payment' => $or->trans_type->shortLabel(),
                'cancelled' => $or->is_cancelled,
                'lines' => $or->items->map(fn ($i) => ['nature' => $i->descript ?: $i->nature, 'amount' => (float) $i->amount])->all(),
            ])->all(),
            'total' => round($receipts->where('is_cancelled', false)->sum(fn (OrHeader $or) => $or->items->sum('amount')), 2),
            'cancelled' => $receipts->where('is_cancelled', true)->count(),
            'remarks' => Remarks::forDate($date),
            'by_office' => $offices !== null,
        ];
    }
}
