<?php

namespace App\Services\Reports;

use App\Support\OfficeScope;

/**
 * What the office wrote about a collection day: the remark kept per fund and
 * date, and the notes entered with that day's deposits. Reports print both
 * under "Remarks", so a day with no receipts still carries them.
 */
final class Remarks
{
    /**
     * One entry per fund, in fund order.
     *
     * @return list<array{fund_no:string,fund_desc:string,remark:string,deposit_notes:list<string>}>
     */
    public static function forDate(string $date): array
    {
        $entries = [];

        $remarks = OfficeScope::table('collection_remarks as r')
            ->leftJoin('funds as f', 'f.fund_no', '=', 'r.fund_no')
            ->where('r.collection_date', $date)->where('r.remarks', '<>', '')
            ->get(['r.fund_no', 'f.fund_desc', 'r.remarks']);
        foreach ($remarks as $r) {
            $entries[(string) $r->fund_no] = ['fund_no' => (string) $r->fund_no, 'fund_desc' => (string) $r->fund_desc, 'remark' => (string) $r->remarks, 'deposit_notes' => []];
        }

        $notes = OfficeScope::table('collection_deposits as cd')
            ->leftJoin('funds as f', 'f.fund_no', '=', 'cd.fund_no')
            ->where('cd.is_deleted', 0)->where('cd.collection_date', $date)
            ->whereNotNull('cd.remarks')->whereRaw("TRIM(cd.remarks) <> ''")
            ->orderBy('cd.fund_no')->orderBy('cd.id')
            ->get(['cd.fund_no', 'f.fund_desc', 'cd.remarks']);
        foreach ($notes as $n) {
            // The previous system stored these HTML-encoded; show what was typed.
            $text = trim(htmlspecialchars_decode((string) $n->remarks, ENT_QUOTES));
            if ($text === '') {
                continue;
            }
            $fund = (string) $n->fund_no;
            $entries[$fund] ??= ['fund_no' => $fund, 'fund_desc' => (string) $n->fund_desc, 'remark' => '', 'deposit_notes' => []];
            if ($text !== $entries[$fund]['remark'] && ! in_array($text, $entries[$fund]['deposit_notes'], true)) {
                $entries[$fund]['deposit_notes'][] = $text;
            }
        }

        ksort($entries, SORT_STRING);

        return array_values($entries);
    }
}
