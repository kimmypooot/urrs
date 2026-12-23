<?php

namespace App\Services\Reports;

use App\Support\OfficeScope;
use App\Support\OrNumberRanges;
use Illuminate\Support\Facades\DB;

/**
 * The Report of Collection: every non-cancelled receipt line in a period, laid
 * out one column per fund, with each fund's grand total and the runs of OR
 * numbers the certification names.
 */
final class DetailedCollection
{
    /**
     * Rows are one per receipt line. The first line of a receipt carries its
     * date, OR number, payor and total (and its office, when all offices are
     * listed); the rest leave them out, as printed.
     *
     * @return array{funds:list<array{fund_no:string,fund_desc:string}>,rows:list<array>,grand:array<string,float>,or_ranges:array,by_office:bool}
     */
    public static function for(string $from, string $to): array
    {
        $funds = DB::table('funds')->orderBy('fund_no')->get(['fund_no', 'fund_desc'])
            ->map(fn ($f) => ['fund_no' => (string) $f->fund_no, 'fund_desc' => self::fundName((string) $f->fund_desc)])->all();

        $grand = array_fill_keys(array_column($funds, 'fund_no'), 0.0);
        $rows = [];
        $orNos = [];
        $previous = null;
        $offices = OfficeScope::labels();

        $lines = OfficeScope::table('or_headers as h')->join('or_items as i', 'i.header_id', '=', 'h.id')
            ->where('h.is_deleted', 0)->where('h.is_cancelled', 0)->whereBetween('h.or_date', [$from, $to])
            ->orderBy('h.or_date')->orderBy('h.or_no')->orderBy('h.id')->orderBy('i.id')
            ->get(['h.id', 'h.office_id', 'h.or_date', 'h.or_no', 'h.payor', 'h.total', 'h.fund_no', 'i.code', 'i.amount']);

        foreach ($lines as $line) {
            $first = $line->id !== $previous;
            $first && $orNos[] = $line->or_no;
            $fundNo = (string) $line->fund_no;
            $rows[] = [
                'date' => $first ? $line->or_date : '', 'or_no' => $first ? $line->or_no : '',
                'office' => $first ? ($offices[$line->office_id] ?? '') : '',
                'payor' => $first ? mb_strtoupper($line->payor) : '', 'total' => $first ? (float) $line->total : null,
                'fund_no' => $fundNo, 'code' => (string) $line->code, 'amount' => (float) $line->amount,
            ];
            $grand[$fundNo] = ($grand[$fundNo] ?? 0) + (float) $line->amount;
            $previous = $line->id;
        }

        return ['funds' => $funds, 'rows' => $rows, 'grand' => $grand, 'or_ranges' => OrNumberRanges::group($orNos), 'by_office' => $offices !== null];
    }

    /** The long trust fund name does not fit a column. */
    public static function fundName(string $desc): string
    {
        return str_ireplace('FISCAL AUTONOMY (TRUST) RECEIPT FUND', 'TRUST FUND', $desc);
    }
}
