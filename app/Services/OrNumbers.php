<?php

namespace App\Services;

use App\Exceptions\OrRefused;
use App\Models\OrHeader;
use App\Support\OfficeScope;
use App\Support\OrNumberRange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Where the next receipt's number comes from. The active range is the only
 * source of new numbers. A number is taken, in this order, from:
 *   1. the recycled pool (numbers freed by deleted receipts), oldest first, but
 *      only numbers INSIDE the active range: numbers from other ranges stay in
 *      the pool and come back only if their own range is activated again;
 *   2. the active range itself, from its counter (never below the range start),
 *      skipping any number already on a receipt.
 * A number held for a receipt lost in a restore (LostReceipts) is never given out.
 * Every number is within the range. No active range, or nothing left in it,
 * means no number: the caller says so.
 */
final class OrNumbers
{
    /** The number the next receipt will get, without taking it. Display only: allocate() decides again, under lock. */
    public static function peek(): ?array
    {
        $range = OfficeScope::own('or_number_ranges')->where('is_active', 1)->orderBy('id')->first();
        if (! $range) {
            return null;
        }

        foreach (self::recycled($range)->get() as $r) {
            if (! OrHeader::ofOffice(OfficeScope::ownerId())->where('or_no', $r->or_no)->exists()) {
                return ['or_no' => $r->or_no, 'source' => 'recycled'];
            }
        }
        if ($range->is_exhausted) {
            return null;
        }

        $next = self::fromCounter($range);

        return $next === null ? null : ['or_no' => $next, 'source' => 'range'];
    }

    /**
     * Takes the next number. Call it inside the transaction that saves the
     * receipt: if saving fails, the number goes back to the pool and the counter
     * back where it was, so a failure leaves no unexplained gap in a numbered sequence.
     */
    public static function allocate(): ?string
    {
        $range = OfficeScope::own('or_number_ranges')->where('is_active', 1)->orderBy('id')->lockForUpdate()->first();
        if (! $range) {
            Log::warning('OR number not allocated: no active OR number range.');

            return null;
        }

        // A pool number is not trusted blindly: the same number can reappear on a
        // receipt after an import or a restore. Any stale entry is dropped.
        while ($recycled = self::recycled($range)->lockForUpdate()->first()) {
            OfficeScope::own('recycled_or_numbers')->where('id', $recycled->id)->delete();
            if (! OrHeader::ofOffice(OfficeScope::ownerId())->where('or_no', $recycled->or_no)->exists()) {
                return $recycled->or_no;
            }
            Log::warning("Stale recycled OR number discarded (already on a receipt): {$recycled->or_no}");
        }

        if ($range->is_exhausted) {
            return null;
        }

        $next = self::fromCounter($range);
        if ($next === null) {
            OfficeScope::own('or_number_ranges')->where('id', $range->id)->update(['is_exhausted' => 1]);

            return null;
        }

        $end = trim((string) $range->range_end) !== '' ? $range->range_end : null;
        $after = ($incremented = OrNumberRange::increment($next)) === null ? null : OrNumberRange::nextFree($incremented, $end);
        OfficeScope::own('or_number_ranges')->where('id', $range->id)->update([
            'current_no' => $after ?? $next,
            'is_exhausted' => $end !== null && $after === null ? 1 : 0,
        ]);

        return $next;
    }

    /**
     * Takes the number a person typed, under the same lock as allocate(), so the
     * two cannot hand out one number twice. It must be in the active range,
     * written the way the range writes its numbers, and on no receipt. The
     * counter stays where it is: numbers skipped over are still issued, and it
     * passes the typed one by itself. Call it inside the transaction that saves
     * the receipt. Typing the very number that was next is the automatic one.
     *
     * @return array{or_no: string, assigned: ?string, manual: bool} `assigned` is what would have been given instead
     */
    public static function claim(string $typed): array
    {
        $range = OfficeScope::own('or_number_ranges')->where('is_active', 1)->orderBy('id')->lockForUpdate()->first()
            ?? throw new OrRefused('There is no active OR number range, so no OR number can be used. Set one under Maintenance, OR Number Ranges.');

        if (! ctype_digit($typed)) {
            throw new OrRefused("OR number {$typed} is not valid: use digits only.");
        }
        $end = trim((string) $range->range_end) !== '' ? $range->range_end : null;
        if (! OrNumberRange::inRange($typed, $range->range_start, $end)) {
            throw new OrRefused("OR number {$typed} is outside the active range (".OrRanges::span($range).'). To use a number from another booklet, activate its range first under Maintenance, OR Number Ranges.');
        }
        $written = OrNumberRange::asWritten($typed, trim($range->range_start));
        if ($written !== $typed) {
            throw new OrRefused("OR number {$typed} is not written the way this range writes its numbers. Use {$written}.");
        }
        if (OrHeader::ofOffice(OfficeScope::ownerId())->where('or_no', $typed)->exists()) {
            throw new OrRefused("OR number {$typed} already exists in the system. Use a different number.");
        }

        $next = self::peek()['or_no'] ?? null;
        if ($next === $typed) {
            return ['or_no' => self::allocate() ?? throw new OrRefused('No OR number is available.'), 'assigned' => $next, 'manual' => false];
        }
        OfficeScope::own('recycled_or_numbers')->where('or_no', $typed)->delete();

        return ['or_no' => $typed, 'assigned' => $next, 'manual' => true];
    }

    /**
     * Checks the number an issued receipt is being changed to. Unlike claim(),
     * any range of the receipt's office will do: the receipt may come from a
     * booklet that is no longer the active one. Takes the number out of the
     * recycled pool. Call it inside the transaction that saves the receipt.
     */
    public static function reuse(string $typed, ?int $office): void
    {
        if (! ctype_digit($typed)) {
            throw new OrRefused("OR number {$typed} is not valid: use digits only.");
        }
        $range = DB::table('or_number_ranges')->where('office_id', $office)->orderByDesc('is_active')->orderBy('id')->lockForUpdate()->get()
            ->first(fn ($r) => OrNumberRange::inRange($typed, $r->range_start, $r->range_end))
            ?? throw new OrRefused("OR number {$typed} is not in any of the office's OR number ranges. Check the number on the printed receipt.");

        $written = OrNumberRange::asWritten($typed, trim($range->range_start));
        if ($written !== $typed) {
            throw new OrRefused("OR number {$typed} is not written the way its range writes its numbers. Use {$written}.");
        }
        LostReceipts::guard($typed, $office);
        DB::table('recycled_or_numbers')->where('office_id', $office)->where('or_no', $typed)->delete();
    }

    /** Pool numbers inside the range, oldest first. */
    private static function recycled(object $range)
    {
        $query = OfficeScope::own('recycled_or_numbers')
            ->whereRaw("or_no REGEXP '^[0-9]+$'")
            ->whereRaw('CAST(or_no AS UNSIGNED) >= CAST(? AS UNSIGNED)', [$range->range_start])
            ->whereNotIn('or_no', array_map('strval', array_keys(LostReceipts::held(OfficeScope::ownerId()))));
        if (trim((string) $range->range_end) !== '') {
            $query->whereRaw('CAST(or_no AS UNSIGNED) <= CAST(? AS UNSIGNED)', [$range->range_end]);
        }

        return $query->orderBy('recycled_at')->orderBy('id');
    }

    private static function fromCounter(object $range): ?string
    {
        $end = trim((string) $range->range_end) !== '' ? $range->range_end : null;
        $from = OrNumberRange::startPoint((string) $range->current_no, $range->range_start, $end);
        $next = $from === null ? null : OrNumberRange::nextFree($from, $end);

        return $next !== null && OrNumberRange::inRange($next, $range->range_start, $end) ? $next : null;
    }
}
