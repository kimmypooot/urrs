<?php

namespace App\Services\Reports;

use App\Support\AccountDescription;
use App\Support\OfficeScope;

/**
 * The Official Cash Book: per fund, every non-cancelled receipt line in date
 * and OR order, with a total after each day and a grand total for the period.
 * Rows are built once here; the screen and the PDF both print them.
 */
final class CashBook
{
    /**
     * @return list<array{fund_no:string,fund_desc:string,col_label:string,total:float,grand_label:string,rows:list<array>}>
     */
    public static function for(string $from, string $to, ?string $fundNo = null): array
    {
        $lines = OfficeScope::table('or_headers as h')->join('or_items as i', 'i.header_id', '=', 'h.id')
            ->leftJoin('account_codes as ac', fn ($j) => $j->on('ac.fund_no', '=', 'h.fund_no')->on('ac.code', '=', 'i.code'))
            ->where('h.is_deleted', 0)->where('h.is_cancelled', 0)->whereBetween('h.or_date', [$from, $to])
            ->when($fundNo, fn ($q) => $q->where('h.fund_no', $fundNo))
            ->orderBy('h.fund_no')->orderBy('h.or_date')->orderBy('h.or_no')->orderBy('i.id')
            ->get(['h.id', 'h.office_id', 'h.or_date', 'h.or_no', 'h.payor', 'h.fund_no', 'h.fund_desc', 'i.nature', 'i.descript', 'i.amount', 'ac.nature as catalogue']);

        $label = 'GRAND TOTAL for the period '.date('F j', strtotime($from)).' to '.date('F j, Y', strtotime($to)).' :';
        $funds = [];
        $offices = OfficeScope::labels();

        foreach ($lines->groupBy(fn ($l) => (string) $l->fund_no) as $fundKey => $fundLines) {
            $desc = DetailedCollection::fundName((string) $fundLines[0]->fund_desc);
            $rows = [];
            $fundTotal = 0.0;

            foreach ($fundLines->groupBy('or_date') as $date => $dayLines) {
                $dayTotal = 0.0;
                $dayShown = false;
                foreach ($dayLines->groupBy('id') as $receipt) {
                    $orShown = false;
                    foreach ($receipt as $line) {
                        $rows[] = [
                            'type' => 'item', 'date' => $dayShown ? '' : $date, 'or_no' => $orShown ? '' : $line->or_no,
                            'office' => $orShown ? '' : ($offices[$line->office_id] ?? ''),
                            'payor' => $orShown ? '' : mb_strtoupper($line->payor),
                            'desc' => AccountDescription::forItem(['descript' => $line->descript, 'nature' => $line->nature, 'catalogue' => $line->catalogue]),
                            'amount' => (float) $line->amount,
                        ];
                        $dayShown = $orShown = true;
                        $dayTotal += (float) $line->amount;
                    }
                }
                $rows[] = ['type' => 'subtotal', 'desc' => "Total on {$desc} :", 'amount' => $dayTotal];
                $fundTotal += $dayTotal;
            }
            $rows[] = ['type' => 'grandtotal', 'desc' => $label, 'amount' => $fundTotal];

            $funds[] = ['fund_no' => $fundKey, 'fund_desc' => $desc, 'col_label' => self::columnLabel($fundKey, $desc), 'total' => $fundTotal, 'grand_label' => $label, 'rows' => $rows];
        }

        return $funds;
    }

    /** The short name over the debit and credit columns. */
    private static function columnLabel(string $fundNo, string $desc): string
    {
        $up = strtoupper($desc);
        foreach (['TRUST', 'TRAINING', 'GENERAL', 'SPECIAL'] as $word) {
            if (str_contains($up, $word)) {
                return $word;
            }
        }

        return $fundNo;
    }
}
