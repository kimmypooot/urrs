<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What an office has already reported or deposited for a receipt's date and
 * fund. Changing such a receipt is allowed, but the saved report no longer
 * matches, so the person is told and the audit log keeps it.
 *
 * Legacy exports are left out: their history does not say which office they were for.
 */
final class ReportedReceipt
{
    /** @return list<string> the saved reports and deposits that count it, named for the person to read */
    public static function reports(?int $office, string $date, string $fund): array
    {
        $of = fn (string $table) => DB::table($table)->where('office_id', $office);
        $day = fn (string $d) => Carbon::parse($d)->format('M j, Y');
        $reports = [];

        if ($of('dcar_reports')->where('collection_date', $date)->exists()) {
            $reports[] = "DCAR for {$day($date)}";
        }
        if ($of('collection_deposits')->where(['collection_date' => $date, 'fund_no' => $fund, 'is_deleted' => 0])->exists()) {
            $reports[] = "Deposit of Fund {$fund} collections for {$day($date)}";
        }
        foreach ($of('raaf_reports')->where('date_from', '<=', $date)->where('date_to', '>=', $date)->orderBy('date_from')->orderBy('id')->get(['date_from', 'date_to']) as $raaf) {
            $reports[] = "RAAF for {$day($raaf->date_from)} to {$day($raaf->date_to)}";
        }

        return $reports;
    }
}
