<?php

namespace App\Http\Controllers\Maintenance;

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
        $ranges = OfficeScope::own('or_number_ranges')->orderByDesc('id')->get();
        $active = $ranges->firstWhere('is_active', 1);

        // Only recycled numbers inside the active range are issued; the rest wait for their own range.
        $inActive = $other = 0;
        foreach (OfficeScope::own('recycled_or_numbers')->pluck('or_no') as $no) {
            $active && OrNumberRange::inRange((string) $no, $active->range_start, trim((string) $active->range_end) !== '' ? $active->range_end : null) ? $inActive++ : $other++;
        }

        return Inertia::render('Maintenance/OrRanges', [
            'ranges' => $ranges->map(fn ($r) => [
                'id' => $r->id, 'range_start' => $r->range_start, 'range_end' => $r->range_end, 'current_no' => $r->current_no,
                'received_date' => $r->received_date, 'source' => $r->source, 'is_active' => (bool) $r->is_active,
                'is_exhausted' => (bool) $r->is_exhausted, 'created_by' => $r->created_by,
            ]),
            'recycled' => ['in_active' => $inActive, 'other' => $other],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'range_start' => ['required', 'string', 'max:10'],
            'range_end' => ['nullable', 'string', 'max:10'],
            'received_date' => ['nullable', 'date'],
            'source' => ['nullable', Rule::in(['beginning', 'receipt'])],
        ]);
        $by = $request->user()->username;
        $start = trim($data['range_start']);
        $end = trim((string) ($data['range_end'] ?? '')) ?: null;
        $source = $data['source'] ?? 'receipt';
        $received = $data['received_date'] ?? now()->toDateString();

        // An OR number belongs to one booklet, issued to one office: refuse a range any office already holds.
        if ($clash = $this->clash($start, $end)) {
            return back()->withErrors(['range_start' => $clash]);
        }

        $result = DB::transaction(function () use ($start, $end, $received, $source, $by) {
            OfficeScope::own('or_number_ranges')->update(['is_active' => 0]);
            $id = OfficeScope::own('or_number_ranges')->insertGetId([
                'range_start' => $start, 'range_end' => $end, 'received_date' => $received, 'source' => $source,
                'current_no' => $start, 'is_active' => 1, 'created_by' => $by, 'office_id' => OfficeScope::ownerId(),
            ]);

            // The counter starts at the first number not already on a receipt (e.g. imported ones).
            return OrRanges::recompute($id);
        });
        AuditEntry::record('record_add', 'or_number_ranges', $start, null, ['start' => $start, 'end' => $end, 'receivedDate' => $received, 'source' => $source, 'next_or' => $result['next'] ?? $start], $by);

        $next = $result['next'] ?? $start;

        return back()->with('status', 'OR number range set. New range is now active.'.($result['skipped'] > 0 ? " Skipped {$result['skipped']} already-issued number(s)." : '')." Next OR: {$next}.");
    }

    /** Says which office already holds numbers in this range, or null when it is free. */
    private function clash(string $start, ?string $end): ?string
    {
        $taken = DB::table('or_number_ranges as r')->leftJoin('offices as o', 'o.id', '=', 'r.office_id')
            ->get(['r.range_start', 'r.range_end', 'r.office_id', 'o.office_name'])
            ->first(fn ($r) => OrNumberRange::overlaps($start, $end, $r->range_start, $r->range_end));
        if (! $taken) {
            return null;
        }
        $span = trim($taken->range_start).($taken->range_end ? ' to '.trim($taken->range_end) : ' onward');

        return $taken->office_id === OfficeScope::ownerId()
            ? "These OR numbers already exist in your own range {$span}."
            : 'These OR numbers already exist: '.($taken->office_name ?? 'another office')." was issued the range {$span}. Each OR number is issued to one office only.";
    }

    public function activate(Request $request, int $range): RedirectResponse
    {
        $by = $request->user()->username;
        $row = null;

        $outcome = DB::transaction(function () use ($range, &$row) {
            $row = OfficeScope::own('or_number_ranges')->where('id', $range)->lockForUpdate()->first();
            if (! $row) {
                return ['error', 'That OR number range no longer exists, so nothing was changed. The list is current.'];
            }
            $span = OrRanges::span($row);
            if ($row->is_exhausted) {
                return ['error', "Range {$span} is used up and cannot be activated. Nothing was changed."];
            }
            if ($row->is_active) {
                return ['status', "Range {$span} is already the active range. Nothing was changed."];
            }

            $prev = OfficeScope::own('or_number_ranges')->where('is_active', 1)->orderBy('id')->lockForUpdate()->first();
            OfficeScope::own('or_number_ranges')->where('is_active', 1)->update(['is_active' => 0]);
            OfficeScope::own('or_number_ranges')->where('id', $range)->update(['is_active' => 1]);

            return ['done', OrRanges::recompute($range), $prev];
        });

        if ($outcome[0] !== 'done') {
            return back()->with($outcome[0], $outcome[1]);
        }
        [, $result, $prev] = $outcome;
        $span = OrRanges::span($row);
        $prevSpan = $prev ? OrRanges::span($prev) : null;
        AuditEntry::record(
            'record_edit', 'or_number_ranges', $row->range_start,
            ['active_range' => $prevSpan, 'next_or' => $prev->current_no ?? null],
            ['active_range' => $span, 'next_or' => $result['next'], 'skipped' => $result['skipped']],
            $by, "OR range {$span} activated".($prevSpan !== null ? "; {$prevSpan} deactivated" : '').'. Next OR: '.($result['next'] ?? 'none, every number already issued').'.',
        );

        if ($result['next'] === null) {
            return back()->with('error', "Range {$span} was activated, but every number in it has already been issued. Activate another range before issuing receipts.");
        }

        return back()->with('status', "Range {$span} activated.".($result['skipped'] > 0 ? " Skipped {$result['skipped']} already-issued OR number(s)." : '')." Next OR: {$result['next']}.");
    }

    public function recompute(int $range): RedirectResponse
    {
        abort_unless(OfficeScope::own('or_number_ranges')->where('id', $range)->exists(), 404);
        $result = OrRanges::recompute($range);

        return back()->with('status', 'Recompute complete. Next OR number: '.($result['next'] ?? '—').'.'.($result['skipped'] > 0 ? " ({$result['skipped']} already-issued number(s) skipped.)" : ''));
    }

    public function destroy(Request $request, int $range): RedirectResponse
    {
        $row = OfficeScope::own('or_number_ranges')->where('id', $range)->first();
        abort_unless($row, 404);
        if ($row->is_active) {
            return back()->with('error', 'Cannot delete the active range. Deactivate it first by setting another range as active.');
        }

        OfficeScope::own('or_number_ranges')->where('id', $range)->delete();
        AuditEntry::record('record_delete', 'or_number_ranges', $row->range_start, (array) $row, null, $request->user()->username);

        return back()->with('status', 'OR number range deleted.');
    }
}
