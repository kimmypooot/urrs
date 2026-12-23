<?php

namespace App\Services;

use App\Exceptions\OrRefused;
use App\Support\OfficeScope;
use App\Support\OrNumberRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Keeping a range's counter honest: where its next free number is. */
final class OrRanges
{
    /**
     * Runs a change to the ranges in a transaction, one at a time across every office: what
     * clash() finds free cannot be registered by another office before this one is saved.
     * (A row lock would not do: the other office's range is a row that is not there yet.)
     *
     * @template T
     *
     * @param  \Closure(): T  $change
     * @return T
     *
     * @throws OrRefused when another change does not finish in time
     */
    public static function oneAtATime(\Closure $change): mixed
    {
        $lock = 'or_ranges:'.md5(DB::connection()->getDatabaseName());
        if ((int) DB::scalar('SELECT GET_LOCK(?, 15)', [$lock]) !== 1) {
            throw new OrRefused('Another office is changing its OR number ranges. Nothing was changed. Try again in a moment.');
        }
        try {
            return DB::transaction($change);
        } finally {
            DB::scalar('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** Says which office already holds a number between these two, in a range or on a receipt; null when they are free. Call it inside oneAtATime(). */
    public static function clash(string $start, ?string $end): ?string
    {
        $taken = DB::table('or_number_ranges as r')->leftJoin('offices as o', 'o.id', '=', 'r.office_id')
            ->get(['r.range_start', 'r.range_end', 'r.office_id', 'o.office_name'])
            ->first(fn ($r) => OrNumberRange::overlaps($start, $end, $r->range_start, $r->range_end));
        if ($taken) {
            $span = trim($taken->range_start).($taken->range_end ? ' to '.trim($taken->range_end) : ' onward');

            return $taken->office_id === OfficeScope::ownerId()
                ? "These OR numbers already exist in your own range {$span}."
                : 'These OR numbers already exist: '.($taken->office_name ?? 'another office')." was issued the range {$span}. Each OR number is issued to one office only.";
        }

        // Another office's receipt that no range covers any more: an import, or a range since removed.
        $used = self::receiptsWithin($start, $end)->whereRaw('NOT (h.office_id <=> ?)', [OfficeScope::ownerId()])
            ->leftJoin('offices as o', 'o.id', '=', 'h.office_id')->orderByRaw('CAST(h.or_no AS UNSIGNED)')->first(['h.or_no', 'o.office_name']);

        if ($used) {
            return "OR number {$used->or_no} is already on a receipt of ".($used->office_name ?? 'another office').'. Each OR number is issued to one office only.';
        }

        // Another office's receipt that a restore lost, and its range with it.
        $held = ! LostReceipts::ready() ? null : LostReceipts::open()->where('l.kind', LostReceipts::MISSING)->whereRaw('NOT (l.office_id <=> ?)', [OfficeScope::ownerId()])->pluck('l.or_no')
            ->first(fn ($no) => ctype_digit((string) $no) && OrNumberRange::inRange($no, $start, $end));

        return $held ? "OR number {$held} is held for another office's receipt that a database restore lost. Each OR number is issued to one office only." : null;
    }

    /** How many receipts of the range's office have a number that no other range of that office covers. */
    public static function onlyCoveredBy(object $range): int
    {
        $others = DB::table('or_number_ranges')->where('office_id', $range->office_id)->where('id', '<>', $range->id)->get(['range_start', 'range_end']);

        return self::receiptsWithin($range->range_start, $range->range_end)->where('h.office_id', $range->office_id)->pluck('h.or_no')
            ->reject(fn ($no) => $others->contains(fn ($o) => OrNumberRange::inRange($no, $o->range_start, $o->range_end)))->count();
    }

    /** Receipts of every office numbered from $start to $end; no end means no upper limit. */
    private static function receiptsWithin(string $start, ?string $end): Builder
    {
        return DB::table('or_headers as h')->where('h.is_deleted', 0)->whereRaw("h.or_no REGEXP '^[0-9]+$'")
            ->whereRaw('CAST(h.or_no AS UNSIGNED) >= ?', [(int) $start])
            ->when(trim((string) $end) !== '', fn ($q) => $q->whereRaw('CAST(h.or_no AS UNSIGNED) <= ?', [(int) $end]));
    }

    /** How many forms the range has. */
    public static function quantity(object $range): int
    {
        return (int) $range->range_end - (int) $range->range_start + 1;
    }

    /** How many of its numbers are on no receipt, counted from the receipts themselves: the saved counter and flag can be out of date. */
    public static function remaining(object $range): int
    {
        // Any row counts, a deleted one too: the unique key would refuse its number.
        $used = DB::table('or_headers')->where('office_id', $range->office_id)->whereRaw("or_no REGEXP '^[0-9]+$'")
            ->whereRaw('CAST(or_no AS UNSIGNED) BETWEEN ? AND ?', [(int) $range->range_start, (int) $range->range_end])
            ->distinct()->count(DB::raw('CAST(or_no AS UNSIGNED)'));

        return max(0, self::quantity($range) - $used);
    }

    /**
     * Moves the range's counter to its first free number, skipping any already on a
     * receipt (an import, a restore, earlier issuing) and marks it used up when none is left.
     *
     * @return array{next: ?string, skipped: int}
     */
    public static function recompute(int $rangeId): array
    {
        $range = OfficeScope::own('or_number_ranges')->where('id', $rangeId)->first();
        if (! $range) {
            return ['next' => null, 'skipped' => 0];
        }

        $end = trim((string) $range->range_end) !== '' ? $range->range_end : null;
        $next = OrNumberRange::nextFree($range->range_start, $end);
        $skipped = $next !== null && is_numeric($range->range_start) && is_numeric($next) ? max(0, (int) $next - (int) $range->range_start) : 0;

        OfficeScope::own('or_number_ranges')->where('id', $rangeId)->update([
            'current_no' => $next ?? $range->current_no,
            'is_exhausted' => $next === null ? 1 : 0,
        ]);

        return ['next' => $next, 'skipped' => $skipped];
    }

    /** "11554001–11554050", or "11554001 onward" for an open range. */
    public static function span(object|array $range): string
    {
        $range = (object) $range;

        return $range->range_start.(trim((string) $range->range_end) !== '' ? '–'.$range->range_end : ' onward');
    }
}
