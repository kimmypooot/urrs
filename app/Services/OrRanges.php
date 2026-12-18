<?php

namespace App\Services;

use App\Support\OfficeScope;
use App\Support\OrNumberRange;

/** Keeping a range's counter honest: where its next free number is. */
final class OrRanges
{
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
