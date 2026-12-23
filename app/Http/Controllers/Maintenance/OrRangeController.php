<?php

namespace App\Http\Controllers\Maintenance;

use App\Exceptions\OrRefused;
use App\Http\Controllers\Controller;
use App\Models\AuditEntry;
use App\Services\OrRanges;
use App\Support\OfficeScope;
use App\Support\OrNumberRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** OR number ranges: the booklets of numbered forms. The active one is the only source of new numbers. */
class OrRangeController extends Controller
{
    public function index(): Response
    {
        $office = OfficeScope::settle();
        $ranges = OfficeScope::own('or_number_ranges')->orderByDesc('id')->get();
        $active = $ranges->where('is_active', 1)->sortBy('id')->first(); // the one issuing uses

        // Only recycled numbers inside the active range are issued; the rest wait for their own range.
        $inActive = $other = 0;
        $free = OfficeScope::own('recycled_or_numbers as r')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('or_headers as h')->whereColumn('h.office_id', 'r.office_id')->whereColumn('h.or_no', 'r.or_no'));
        foreach ($free->pluck('r.or_no') as $no) {
            $active && OrNumberRange::inRange((string) $no, $active->range_start, $active->range_end) ? $inActive++ : $other++;
        }

        return Inertia::render('Maintenance/OrRanges', [
            'ranges' => $ranges->map(fn ($r) => [
                'id' => $r->id, 'range_start' => $r->range_start, 'range_end' => $r->range_end, 'current_no' => $r->current_no,
                'received_date' => $r->received_date, 'source' => $r->source, 'is_active' => (bool) $r->is_active,
                'created_by' => $r->created_by, 'quantity' => OrRanges::quantity($r), 'remaining' => OrRanges::remaining($r),
            ]),
            'office' => $office === null ? null : ['id' => $office, 'name' => DB::table('offices')->where('id', $office)->value('office_name')],
            'recycled' => ['in_active' => $inActive, 'other' => $other],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'range_start' => ['required', 'string', 'max:10', 'regex:/^\s*[0-9]+\s*$/'],
            'range_end' => ['required', 'string', 'max:10', 'regex:/^\s*[0-9]+\s*$/'],
            'received_date' => ['nullable', 'date'],
            'source' => ['nullable', Rule::in(['beginning', 'receipt'])],
        ], ['range_start.regex' => 'Use digits only, as printed on the form.', 'range_end.regex' => 'Use digits only, as printed on the form.']);
        if (OfficeScope::settle() === null) {
            return back()->with('error', OfficeScope::missing());
        }
        $by = $request->user()->username;
        $start = trim($data['range_start']);
        $end = trim($data['range_end']);
        $source = $data['source'] ?? 'receipt';
        $received = $data['received_date'] ?? now()->toDateString();

        if (OrNumberRange::cmp($end, $start) < 0) {
            return back()->withErrors(['range_end' => "The ending OR number comes before the starting one, {$start}."]);
        }

        $clash = null;
        try {
            $range = OrRanges::oneAtATime(function () use ($start, $end, $received, $source, $by, &$clash) {
                // An OR number belongs to one booklet, issued to one office: refuse numbers any office already holds or used.
                if ($clash = OrRanges::clash($start, $end)) {
                    return null;
                }
                // Saved for later: the range in use goes on issuing until someone activates another.
                $id = OfficeScope::own('or_number_ranges')->insertGetId([
                    'range_start' => $start, 'range_end' => $end, 'received_date' => $received, 'source' => $source,
                    'current_no' => $start, 'is_active' => 0, 'created_by' => $by, 'office_id' => OfficeScope::ownerId(),
                ]);

                // The counter starts at the first number not already on a receipt (e.g. imported ones).
                OrRanges::recompute($id);
                $range = OfficeScope::own('or_number_ranges')->where('id', $id)->first();
                AuditEntry::record('record_add', 'or_number_ranges', $start, null, ['start' => $start, 'end' => $end, 'quantity' => OrRanges::quantity($range), 'receivedDate' => $received, 'source' => $source, 'is_active' => false], $by);

                return $range;
            });
        } catch (OrRefused $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($clash) {
            return back()->withErrors(['range_start' => $clash]);
        }

        return back()->with('status', 'OR number range '.OrRanges::span($range).' saved: '.number_format(OrRanges::quantity($range)).' numbers, '.number_format(OrRanges::remaining($range)).' unused. It is not active yet: activate it when you are ready to issue from it.');
    }

    /**
     * Makes a range the one that issues. `active_id` is the range the page showed as active: a choice made
     * before someone else changed it is refused. Leaving a range that still has numbers needs a reason.
     */
    public function activate(Request $request, int $range): RedirectResponse
    {
        OfficeScope::settle();
        $data = $request->validate(['active_id' => ['nullable', 'integer'], 'reason' => ['nullable', 'string', 'max:255']]);
        $by = $request->user()->username;
        $seen = $request->exists('active_id') ? (int) ($data['active_id'] ?? 0) : null;
        $reason = trim((string) ($data['reason'] ?? ''));
        $row = null;

        try {
            [$kind, $message] = OrRanges::oneAtATime(function () use ($range, $seen, $reason, $by, &$row) {
                // All of the office's ranges, in one order, so nothing issues from any of them while this decides.
                $ranges = OfficeScope::own('or_number_ranges')->orderBy('id')->lockForUpdate()->get();
                $row = $ranges->firstWhere('id', $range);
                if (! $row) {
                    return ['error', 'That OR number range no longer exists, so nothing was changed. The list is current.'];
                }
                $span = OrRanges::span($row);
                if ($row->is_active) {
                    return ['status', "Range {$span} is already the active range. Nothing was changed."];
                }
                $current = $ranges->firstWhere('is_active', 1);
                if ($seen !== (int) ($current->id ?? 0)) {
                    return ['error', ($current ? 'The active range is now '.OrRanges::span($current) : 'There is no active range now').': it changed after you opened this page. Nothing was changed. Check the list, then choose again.'];
                }
                if (OrRanges::remaining($row) === 0) {
                    return ['error', "Range {$span} is used up and cannot be activated. Nothing was changed."];
                }
                $left = $current ? OrRanges::remaining($current) : 0;
                if ($left > 0 && $reason === '') {
                    return ['reason', 'Range '.OrRanges::span($current).' still has '.number_format($left).' unused number'.($left === 1 ? '' : 's').'. Say why you are changing ranges.'];
                }

                OfficeScope::own('or_number_ranges')->where('is_active', 1)->update(['is_active' => 0]);
                OfficeScope::own('or_number_ranges')->where('id', $range)->update(['is_active' => 1]);
                $result = OrRanges::recompute($range);
                AuditEntry::record(
                    'record_edit', 'or_number_ranges', $row->range_start,
                    ['active_range' => $current ? OrRanges::span($current) : null, 'next_or' => $current->current_no ?? null, 'remaining' => $left],
                    ['active_range' => $span, 'next_or' => $result['next'], 'skipped' => $result['skipped'], 'reason' => $reason === '' ? null : $reason],
                    $by, "OR range {$span} activated".($current ? '; '.OrRanges::span($current).' deactivated' : '').". Next OR: {$result['next']}.",
                );

                return ['status', "Range {$span} activated.".($result['skipped'] > 0 ? " Skipped {$result['skipped']} already-issued OR number(s)." : '')." Next OR: {$result['next']}."];
            });
        } catch (OrRefused $e) {
            [$kind, $message] = ['error', $e->getMessage()];
        }

        if ($kind === 'reason') {
            return back()->withErrors(['reason' => $message]);
        }
        if ($kind === 'error') {
            AuditEntry::record('or_range_refused', 'or_number_ranges', $row->range_start ?? "id {$range}", null, null, $by, 'Activation refused. '.$message);
        }

        return back()->with($kind, $message);
    }

    public function recompute(Request $request, int $range): RedirectResponse
    {
        OfficeScope::settle();
        try {
            $result = OrRanges::oneAtATime(function () use ($request, $range) {
                $find = fn () => OfficeScope::own('or_number_ranges')->where('id', $range)->lockForUpdate()->first();
                $facts = fn (object $r) => ['next_or' => $r->current_no, 'used_up' => (bool) $r->is_exhausted];
                $before = $find() ?? abort(404);
                $result = OrRanges::recompute($range);
                AuditEntry::record('record_edit', 'or_number_ranges', $before->range_start, $facts($before), $facts($find()), $request->user()->username, 'OR range '.OrRanges::span($before).': next number recomputed.');

                return $result;
            });
        } catch (OrRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Recompute complete. Next OR number: '.($result['next'] ?? 'none, every number is on a receipt').'.'.($result['skipped'] > 0 ? " ({$result['skipped']} already-issued number(s) skipped.)" : ''));
    }

    public function destroy(Request $request, int $range): RedirectResponse
    {
        OfficeScope::settle();
        try {
            $refused = OrRanges::oneAtATime(function () use ($request, $range) {
                $row = OfficeScope::own('or_number_ranges')->where('id', $range)->lockForUpdate()->first();
                abort_unless($row, 404);
                if ($row->is_active) {
                    return 'Cannot delete the active range. Deactivate it first by setting another range as active.';
                }
                // Without its range, a number already used here could be registered by another office and issued again.
                if ($used = OrRanges::onlyCoveredBy($row)) {
                    return 'Range '.OrRanges::span($row).' cannot be deleted: its numbers are on '.number_format($used).' receipt'.($used === 1 ? '' : 's').'. Nothing was changed.';
                }

                OfficeScope::own('or_number_ranges')->where('id', $range)->delete();
                AuditEntry::record('record_delete', 'or_number_ranges', $row->range_start, (array) $row, null, $request->user()->username);

                return null;
            });
        } catch (OrRefused $e) {
            $refused = $e->getMessage();
        }

        return $refused ? back()->with('error', $refused) : back()->with('status', 'OR number range deleted.');
    }
}
