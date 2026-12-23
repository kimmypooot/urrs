<?php

namespace App\Services;

use App\Exceptions\OrRefused;
use App\Support\OfficeScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The receipts a restore undid. The payors hold the paper copies, so the number of a missing one is held:
 * it is given to nothing but that receipt, entered again. A missing receipt leaves the list once it is
 * entered; a changed or deleted one when its office says it has been put right.
 */
final class LostReceipts
{
    public const MISSING = 'missing';

    public const CHANGED = 'changed';

    public const DELETED = 'deleted';

    /** Not until the migration has run. */
    public static function ready(): bool
    {
        return Schema::hasTable('restore_receipts');
    }

    /** Those still to be dealt with, whichever office's. */
    public static function open(): Builder
    {
        return self::stillOpen(DB::table('restore_receipts as l'));
    }

    /** Those of the offices this person sees. */
    public static function shown(): Builder
    {
        return self::stillOpen(OfficeScope::table('restore_receipts as l'));
    }

    private static function stillOpen(Builder $q): Builder
    {
        return $q->whereNull('l.done_at')->where(fn ($w) => $w->where('l.kind', '<>', self::MISSING)
            ->orWhereNotExists(fn ($s) => $s->selectRaw('1')->from('or_headers as h')->whereColumn('h.office_id', 'l.office_id')->whereColumn('h.or_no', 'l.or_no')));
    }

    /** @return array<string, float> the office's held numbers, with the total each receipt had */
    public static function held(?int $office): array
    {
        return self::ready()
            ? self::open()->where('l.kind', self::MISSING)->where('l.office_id', $office)->pluck('l.total', 'l.or_no')->map(fn ($t) => (float) $t)->all()
            : [];
    }

    /** Refuses a held number for anything but its own receipt, known by its total ($total null: for nothing at all). */
    public static function guard(string $orNo, ?int $office, ?float $total = null): void
    {
        $was = self::held($office)[$orNo] ?? null;
        if ($was !== null && ($total === null || abs($was - $total) >= 0.005)) {
            throw new OrRefused("OR number {$orNo} is held: a receipt for ₱".number_format($was, 2).' was issued with it and lost in a database restore. Enter that receipt again as it was, or use another number. See Receipts to Enter Again.');
        }
    }

    /** The receipt was entered again and then deleted: its number is as free as any other. */
    public static function release(string $orNo, ?int $office): void
    {
        self::ready() && DB::table('restore_receipts')->where('kind', self::MISSING)->where('office_id', $office)->where('or_no', $orNo)->delete();
    }

    /**
     * Keeps what a restore undid. $before are the ones still open from an earlier restore: the restored
     * table does not know them.
     *
     * @param  array{missing: list<array<string,mixed>>, changed: list<array<string,mixed>>, deleted: list<array<string,mixed>>}  $lost
     * @param  list<array<string,mixed>>  $before
     */
    public static function keep(array $lost, string $file, array $before): void
    {
        $columns = array_flip(['office_id', 'or_no', 'or_date', 'payor', 'fund_no', 'total', 'is_cancelled', 'created_by']);
        $rows = array_map(fn ($r) => array_diff_key($r, ['id' => 0]), $before);
        foreach ($lost as $kind => $receipts) {
            foreach ($receipts as $r) {
                $r = array_intersect_key($r, $columns);
                $rows[] = ['total' => $r['total'] ?? 0, 'is_cancelled' => $r['is_cancelled'] ?? 0] + $r + ['kind' => $kind, 'restored_from' => mb_substr($file, 0, 255), 'restored_at' => now(), 'done_by' => null, 'done_at' => null];
            }
        }

        $key = fn (array $r) => "{$r['kind']}|{$r['office_id']}|{$r['or_no']}";
        $known = self::open()->get()->mapWithKeys(fn ($r) => [$key((array) $r) => true]);
        // The latest word on a receipt is this restore's.
        $rows = collect($rows)->keyBy($key)->diffKeys($known)->values();
        $names = ['office_id', 'kind', 'or_no', 'or_date', 'payor', 'fund_no', 'total', 'is_cancelled', 'created_by', 'restored_from', 'restored_at', 'done_by', 'done_at'];
        $rows->map(fn ($r) => array_replace(array_fill_keys($names, null), $r))->chunk(500)->each(fn ($c) => DB::table('restore_receipts')->insert($c->all()));
    }
}
