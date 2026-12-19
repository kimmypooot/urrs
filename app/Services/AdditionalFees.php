<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fees that come with another fee. A preset fee in the Fiscal Autonomy fund (02)
 * can be flagged to bring along the Legal Research Fee and/or Photo Capture;
 * those two lines are added for the person, marked origin 'system'.
 *
 * @phpstan-type Line array{code:string,nature:string,descript:string,amount:float,origin:string}
 */
final class AdditionalFees
{
    public const FUND = '02';

    /** account code => the preset-fee flag that switches it on */
    private const FEES = ['628-06-01' => 'with_legal_research', '680' => 'with_photo_capture'];

    private static function isAdditional(string $code): bool
    {
        return isset(self::FEES[trim($code)]);
    }

    /**
     * Lines for a NEW receipt: a full recompute, so it cannot produce a
     * duplicate however the lines arrived. Adds the fees the lines imply,
     * withdraws automatic lines nothing implies now, and prices the automatic
     * ones from the preset fee as it is today.
     *
     * @param  list<Line>  $items
     * @return list<Line>
     */
    public static function forIssue(array $items, string $fundNo): array
    {
        if ($fundNo !== self::FUND) {
            return self::withoutAutomatic($items);
        }

        $implied = self::implied($items, $fundNo);
        $out = [];
        foreach ($items as $it) {
            if (self::isAdditional($it['code']) && $it['origin'] === 'system') {
                if (! isset($implied[$it['code']])) {
                    continue;
                }
                $it['amount'] = $implied[$it['code']]['amount'];
            }
            $out[] = $it;
        }

        return self::withImplied($out, $implied);
    }

    /**
     * Lines to save when an issued receipt is edited. An issued receipt is a
     * historical record: this adds a fee the changes newly imply, but never
     * removes a saved line because a preset fee was reconfigured since, and
     * never rewrites a saved amount. Only when the receipt is no longer under
     * fund 02 do its automatic lines go (they belong to that fund's rule).
     *
     * @param  list<Line>  $items
     * @return list<Line>
     */
    public static function forEdit(array $items, string $fundNo): array
    {
        return $fundNo !== self::FUND ? self::withoutAutomatic($items) : self::withImplied($items, self::implied($items, $fundNo));
    }

    /** @param list<Line> $items @return list<Line> */
    private static function withoutAutomatic(array $items): array
    {
        return array_values(array_filter($items, fn ($it) => ! (self::isAdditional($it['code']) && $it['origin'] === 'system')));
    }

    /**
     * @param  list<Line>  $items
     * @param  array<string, Line>  $implied
     * @return list<Line>
     */
    private static function withImplied(array $items, array $implied): array
    {
        $present = array_column($items, 'code');
        foreach ($implied as $code => $line) {
            if (! in_array((string) $code, $present, true)) { // an integer-looking key comes back as an int
                $items[] = $line;
            }
        }

        return array_values($items);
    }

    /**
     * The additional fees the operator's own lines call for, as lines ready to add.
     *
     * @param  list<Line>  $items
     * @return array<string, Line>
     */
    private static function implied(array $items, string $fundNo): array
    {
        $implied = [];
        foreach ($items as $it) {
            if ($it['origin'] === 'system' || self::isAdditional($it['code'])) {
                continue;
            }
            $preset = DB::table('preset_fees')->where(['fund_no' => $fundNo, 'code' => $it['code']])->first();
            foreach (self::FEES as $key => $flag) {
                $code = (string) $key; // PHP stores the key '680' as an integer
                if (! $preset || ! $preset->{$flag} || $code === $it['code']) {
                    continue;
                }
                $row = self::lookup($code);
                if ($row === null) {
                    Log::warning("Additional fee {$code} is on preset fee {$fundNo}/{$it['code']} but has no account code or preset fee row.");

                    continue;
                }
                $implied[$code] = ['code' => $code, 'nature' => $row->nature, 'descript' => $row->descript, 'amount' => (float) $row->amount, 'origin' => 'system'];
            }
        }

        return $implied;
    }

    private static function lookup(string $code): ?object
    {
        return DB::table('account_codes as ac')
            ->leftJoin('preset_fees as pf', fn ($j) => $j->on('pf.fund_no', 'ac.fund_no')->on('pf.code', 'ac.code'))
            ->where(['ac.fund_no' => self::FUND, 'ac.code' => $code])
            ->first(['ac.nature', DB::raw("COALESCE(NULLIF(pf.or_description, ''), pf.shrt_desc, ac.nature) AS descript"), DB::raw('COALESCE(pf.amount, 0) AS amount')]);
    }
}
