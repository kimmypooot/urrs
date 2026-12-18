<?php

namespace App\Services\Reports;

use App\Support\AccountDescription;
use App\Support\OfficeScope;
use App\Support\OrDescription;

/**
 * The Summary Report of Collection: per fund, what was collected under each
 * account code and description in a period (cancelled and deleted receipts
 * left out). Lines that differ only in a copy count are one row.
 */
final class SummaryCollection
{
    /**
     * @return array{funds:list<array{fund_no:string,fund_desc:string,codes:list<array{code:string,description:string,amount:float}>,total:float}>,grand:float}
     */
    public static function for(string $from, string $to): array
    {
        // Grouped by description as well as code: one code collected under two wordings is two rows, each with the amount actually collected under it.
        $lines = OfficeScope::table('or_headers as h')->join('or_items as i', 'i.header_id', '=', 'h.id')
            ->leftJoin('account_codes as ac', fn ($j) => $j->on('ac.fund_no', '=', 'i.fund_no')->on('ac.code', '=', 'i.code'))
            ->where('h.is_deleted', 0)->where('h.is_cancelled', 0)->whereBetween('h.or_date', [$from, $to])
            ->groupBy('h.fund_no', 'h.fund_desc', 'i.code', 'i.descript', 'i.nature', 'ac.nature')
            ->orderBy('h.fund_no')->orderBy('i.code')->orderBy('i.descript')->orderBy('i.nature')
            ->selectRaw('h.fund_no, h.fund_desc, i.code, i.descript, i.nature, ac.nature AS catalogue, SUM(i.amount) AS total_amount')
            ->get();

        $funds = [];
        $rows = [];
        foreach ($lines as $line) {
            $fundNo = (string) $line->fund_no;
            $description = OrDescription::withoutCopies(AccountDescription::forItem((array) $line));
            // The account code is the first key: two codes never merge, whatever their wording.
            $key = "{$fundNo}\0{$line->code}\0{$description}";

            $funds[$fundNo] ??= ['fund_no' => $fundNo, 'fund_desc' => DetailedCollection::fundName((string) $line->fund_desc), 'codes' => [], 'total' => 0.0];
            if (! isset($rows[$key])) {
                $rows[$key] = count($funds[$fundNo]['codes']);
                $funds[$fundNo]['codes'][] = ['code' => (string) $line->code, 'description' => $description, 'amount' => 0.0];
            }
            $funds[$fundNo]['codes'][$rows[$key]]['amount'] += (float) $line->total_amount;
            $funds[$fundNo]['total'] += (float) $line->total_amount;
        }

        return ['funds' => array_values($funds), 'grand' => array_sum(array_column($funds, 'total'))];
    }
}
