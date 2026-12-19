<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Account codes numbered one after the other under a base code, as the seminar
 * fees are: 622-01, then 622-01-1, 622-01-2 and so on, all with one nature of
 * collection. Only such a series gets a suggested next code. The suggestion is
 * read from the codes on file; it is not an approval of the code.
 *
 * Numbers are compared as numbers (622-01-08 is 8), and a gap is never offered.
 *
 * @phpstan-type Series array{fund_no:string,nature:string,base:string,last:string,next:string,category_id:?int,subcategory_id:?int}
 */
final class AccountCodeSeries
{
    /** Codes under the base, with its nature, before they count as a pattern. */
    private const MIN_MEMBERS = 2;

    private const COLUMNS = ['fund_no', 'code', 'nature', 'category_id', 'subcategory_id'];

    /** The series of each nature, as the Add windows need them. @return list<Series> */
    public static function all(): array
    {
        return DB::table('account_codes')->get(self::COLUMNS)->groupBy('fund_no')
            ->flatMap(fn (Collection $codes) => $codes->groupBy(fn ($c) => self::key($c->nature))->map(fn (Collection $group) => self::read($group, $codes)))
            ->filter()->values()->all();
    }

    /** @return Series|null */
    public static function find(string $fundNo, string $nature): ?array
    {
        $codes = DB::table('account_codes')->where('fund_no', $fundNo)->get(self::COLUMNS);

        return self::read($codes->filter(fn ($c) => self::key($c->nature) === self::key($nature)), $codes);
    }

    /**
     * The series as it is now, held until the transaction ends so two people adding at once are decided one
     * after the other. Call it before anything else is read in the transaction, or the read can be out of date.
     *
     * @param  Series  $series
     * @return Series|null
     */
    public static function hold(array $series): ?array
    {
        DB::table('account_codes')->where('fund_no', $series['fund_no'])->where('code', $series['base'])->lockForUpdate()->first();

        return self::find($series['fund_no'], $series['nature']);
    }

    /**
     * Why the code cannot be added to the series, else null: its next code is the only one taken.
     *
     * @param  Series  $series
     */
    public static function refusal(array $series, string $code): ?string
    {
        return $code === $series['next'] ? null
            : "{$code} is not the next code of this nature. The next is {$series['next']}. Nothing was saved; check the code and save again.";
    }

    /**
     * @param  Collection<int, object>  $group  the codes of one nature
     * @param  Collection<int, object>  $codes  every code of the fund
     * @return Series|null
     */
    private static function read(Collection $group, Collection $codes): ?array
    {
        $bases = $group->filter(fn ($b) => $group->filter(fn ($c) => self::number($b->code, $c->code) !== null)->count() >= self::MIN_MEMBERS);
        if ($bases->count() !== 1) {
            return null;
        }
        $base = $bases->first();

        // Every code under the base counts, whatever its nature now says: one can be reworded on its own.
        $members = $codes->pluck('code')->filter(fn ($code) => str_starts_with($code, $base->code.'-'));
        if ($members->contains(fn ($code) => self::number($base->code, $code) === null)) {
            return null;
        }
        // The style most codes use is the one suggested; a mostly zero-padded series has no agreed width to follow.
        $padded = $members->filter(fn ($code) => str_starts_with(substr($code, strlen($base->code) + 1), '0'))->count();
        if ($padded * 2 >= $members->count()) {
            return null;
        }

        // A code can also survive on receipts only (imported or synchronised ones).
        $onReceipts = DB::table('or_items')->where('fund_no', $base->fund_no)->where('code', 'like', addcslashes($base->code, '\\%_').'-%')->distinct()->pluck('code');
        $used = $members->concat($onReceipts)->map(fn ($code) => self::number($base->code, $code))->reject(fn ($n) => $n === null)->unique()->sort()->values();

        return [
            'fund_no' => (string) $base->fund_no,
            'nature' => trim($base->nature),
            'base' => $base->code,
            'last' => $members->sortBy(fn ($code) => self::number($base->code, $code))->last(),
            'next' => $base->code.'-'.($used->last() + 1),
            // A new code starts with the classification of its base.
            'category_id' => $base->category_id,
            'subcategory_id' => $base->subcategory_id,
        ];
    }

    /** The number a code has under the base, or null when it is not directly under it. */
    private static function number(string $base, string $code): ?int
    {
        return preg_match('/^'.preg_quote($base, '/').'-(\d{1,9})$/', $code, $m) ? (int) $m[1] : null;
    }

    private static function key(string $nature): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $nature)));
    }
}
