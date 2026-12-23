<?php

namespace App\Services;

use App\Support\OfficeScope;
use App\Support\OfficeSettings;

/**
 * How many Official Receipt numbers can still be issued, and whether that is low enough to warn
 * about (the "Low OR Number Alert Threshold" setting). The count mirrors OrNumbers, which is what
 * hands numbers out: the recycled pool inside the active range first, then the range from its
 * counter, skipping numbers already on a receipt. Funds share one sequence. A range that is set
 * up but not active is not counted. evaluate() and message() are pure; snapshot() only reads.
 */
final class OrInventory
{
    public const DEFAULT_THRESHOLD = 10;

    public const OK = 'ok';

    public const LOW = 'low';

    public const EXHAUSTED = 'exhausted';

    public const NONE = 'none';

    public const UNLIMITED = 'unlimited';

    public const UNKNOWN = 'unknown';

    /** No settings row gives the default; a whole number 1–999 is used; anything else turns the warning off. */
    public static function parseThreshold(?string $raw): ?int
    {
        if ($raw === null) {
            return self::DEFAULT_THRESHOLD;
        }
        $raw = trim($raw);

        return ($raw !== '' && ctype_digit($raw) && strlen($raw) <= 4 && (int) $raw >= 1 && (int) $raw <= 999) ? (int) $raw : null;
    }

    /**
     * @param  array{range: ?array, range_free: ?int, recycled: int, countable: bool}  $facts
     */
    public static function evaluate(array $facts, ?int $threshold, ?string $thresholdRaw = null, ?array $nextRange = null): array
    {
        $range = $facts['range'];
        $out = [
            'status' => self::OK, 'remaining' => null, 'threshold' => $threshold, 'threshold_valid' => $threshold !== null,
            'threshold_raw' => $thresholdRaw, 'range_id' => isset($range['id']) ? (int) $range['id'] : null,
            'range_start' => $range['range_start'] ?? null, 'range_end' => $range['range_end'] ?? null, 'next_range' => $nextRange,
        ];
        if ($range !== null && empty($facts['countable'])) {
            return ['status' => self::UNKNOWN] + $out;
        }
        $usable = $range !== null && empty($range['is_exhausted']);
        if ($usable && $facts['range_free'] === null) {
            return ['status' => self::UNLIMITED] + $out; // an open-ended range cannot run low
        }
        // With no active range nothing can be issued, recycled numbers included.
        $remaining = ($usable ? max(0, (int) $facts['range_free']) : 0) + ($range !== null ? max(0, $facts['recycled']) : 0);
        $out['remaining'] = $remaining;
        if ($remaining === 0) {
            $out['status'] = $range === null ? self::NONE : self::EXHAUSTED;
        } elseif ($threshold !== null && $remaining <= $threshold) {
            $out['status'] = self::LOW;
        }

        return $out;
    }

    public static function needsWarning(array $inv): bool
    {
        return in_array($inv['status'] ?? '', [self::LOW, self::EXHAUSTED, self::NONE], true);
    }

    /** One wording for the receipt page and the dashboard. Null when nothing needs saying. */
    public static function message(array $inv): ?array
    {
        $next = null;
        if (! empty($inv['next_range']['range_start'])) {
            $nr = $inv['next_range'];
            $next = 'A further range ('.$nr['range_start'].(($nr['range_end'] ?? '') !== '' ? '–'.$nr['range_end'] : ' onward').') is set up but not yet active.';
        }
        switch ($inv['status'] ?? '') {
            case self::LOW:
                $n = (int) $inv['remaining'];
                $m = ['level' => 'warning', 'title' => 'Low Official Receipt Number Alert', 'summary' => number_format($n).' receipt number'.($n === 1 ? '' : 's').' remaining',
                    'lead' => 'The available Official Receipt numbers are running low.',
                    'guidance' => 'Please coordinate the replenishment or reassignment of OR numbers as appropriate.'];
                $facts = 'Remaining OR numbers: '.number_format($n).'. Alert threshold: '.number_format((int) $inv['threshold']).'.';
                break;
            case self::EXHAUSTED:
                $span = ($inv['range_start'] ?? '') !== '' ? ' in the active range ('.$inv['range_start'].'–'.$inv['range_end'].')' : '';
                $m = ['level' => 'danger', 'title' => 'Official Receipt Numbers Used Up', 'summary' => 'No receipt numbers remain',
                    'lead' => 'No Official Receipt numbers remain'.$span.'.',
                    'guidance' => 'Receipts cannot be numbered automatically until a new OR number range is activated under Maintenance → OR Number Ranges.'];
                $facts = 'Remaining OR numbers: 0.';
                break;
            case self::NONE:
                $m = ['level' => 'danger', 'title' => 'No Active OR Number Range', 'summary' => 'No active OR number range',
                    'lead' => 'There is no active OR number range.',
                    'guidance' => 'Receipts cannot be issued until an OR number range is activated under Maintenance → OR Number Ranges.'];
                $facts = '';
                break;
            default:
                return null;
        }
        $m['next'] = $next;
        $m['text'] = trim($m['lead'].' '.$facts.' '.$m['guidance'].($next ? ' '.$next : ''));

        return $m;
    }

    /** The current position, read from the database. */
    public static function snapshot(): array
    {
        $raw = OfficeSettings::get('low_or_number_alert', OfficeScope::ownerId());

        $range = OfficeScope::own('or_number_ranges')->where('is_active', 1)->orderBy('id')->first(['id', 'range_start', 'range_end', 'current_no', 'is_exhausted']);
        $range = $range ? (array) $range : null;

        // Free to nothing but the receipts they are held for.
        $held = array_map('strval', array_keys(LostReceipts::held(OfficeScope::ownerId())));
        $countable = true;
        $free = null;
        $span = null;
        if ($range !== null) {
            $end = (string) ($range['range_end'] ?? '');
            $cur = (string) $range['current_no'];
            if (! ctype_digit($cur) || ($end !== '' && ! ctype_digit($end))) {
                $countable = false;
            } elseif ($end !== '' && empty($range['is_exhausted'])) {
                $from = max((int) $cur, (int) $range['range_start']);
                $to = (int) $end;
                $free = 0;
                if ($from <= $to) {
                    $span = [$from, $to];
                    // Any row counts: the unique key on or_no would refuse the number.
                    $used = OfficeScope::own('or_headers')->whereRaw("or_no REGEXP '^[0-9]+$'")->whereRaw('CAST(or_no AS UNSIGNED) BETWEEN ? AND ?', [$from, $to])->count();
                    $kept = count(array_filter($held, fn ($no) => ctype_digit($no) && (int) $no >= $from && (int) $no <= $to));
                    $free = max(0, ($to - $from + 1) - $used - $kept);
                }
            }
        }

        // Recycled numbers the allocator would accept: inside the active range, not already on a
        // receipt, and not inside the free span (counted once, above).
        $recycled = 0;
        if ($range !== null && $countable && ctype_digit((string) $range['range_start'])) {
            $q = OfficeScope::own('recycled_or_numbers as r')->whereNotIn('r.or_no', $held)
                ->whereNotExists(fn ($s) => OfficeScope::ownApply($s->selectRaw('1')->from('or_headers as h')->whereColumn('h.or_no', 'r.or_no'), 'h.office_id'))
                ->whereRaw("r.or_no REGEXP '^[0-9]+$'")->whereRaw('CAST(r.or_no AS UNSIGNED) >= ?', [(int) $range['range_start']]);
            if ((string) ($range['range_end'] ?? '') !== '') {
                $q->whereRaw('CAST(r.or_no AS UNSIGNED) <= ?', [(int) $range['range_end']]);
            }
            if ($span !== null) {
                $q->whereRaw('NOT (CAST(r.or_no AS UNSIGNED) BETWEEN ? AND ?)', $span);
            }
            $recycled = $q->count();
        }

        $next = OfficeScope::own('or_number_ranges')->where('is_active', 0)->orderBy('id')->get()->first(fn ($r) => OrRanges::remaining($r) > 0);

        return self::evaluate(['range' => $range, 'range_free' => $free, 'recycled' => $recycled, 'countable' => $countable], self::parseThreshold($raw), $raw, $next ? (array) $next : null);
    }

    /** What the browser needs: the figures and the words. */
    public static function forClient(array $inv): array
    {
        return [
            'status' => $inv['status'], 'remaining' => $inv['remaining'], 'threshold' => $inv['threshold'], 'threshold_valid' => $inv['threshold_valid'],
            'warn' => self::needsWarning($inv), 'message' => self::message($inv),
        ];
    }
}
