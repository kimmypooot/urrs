<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\AuditEntry;
use App\Models\Fund;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Funds: the numbered funds receipts are issued under. */
class FundController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Maintenance/Funds', [
            'funds' => Fund::orderBy('fund_no')->get(['fund_no', 'fund_desc', 'fund_acct']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fund_no' => ['required', 'string', 'max:5', 'regex:/^[A-Za-z0-9]+$/', 'unique:funds,fund_no'],
            'fund_desc' => ['required', 'string', 'max:75'],
            'fund_acct' => ['nullable', 'string', 'max:25'],
        ], ['fund_no.unique' => 'Fund No. already exists.', 'fund_no.regex' => 'Use letters and numbers only.']);
        $data['fund_no'] = strtoupper($data['fund_no']);
        $data['fund_acct'] ??= '';

        Fund::forceCreate($data);
        AuditEntry::record('record_add', 'funds', $data['fund_no'], null, $data, $request->user()->username);

        return back()->with('status', 'Fund added successfully.');
    }

    public function update(Request $request, string $fund): RedirectResponse
    {
        $row = Fund::findOrFail($fund);
        $data = $request->validate([
            'fund_desc' => ['required', 'string', 'max:75'],
            'fund_acct' => ['nullable', 'string', 'max:25'],
        ]);
        $data['fund_acct'] ??= '';
        $old = $row->only('fund_desc', 'fund_acct');

        $row->forceFill($data)->save();
        AuditEntry::record('record_edit', 'funds', $row->fund_no, $old, $data, $request->user()->username);

        return back()->with('status', 'Fund updated successfully.');
    }

    public function destroy(Request $request, string $fund): RedirectResponse
    {
        $row = Fund::findOrFail($fund);

        if (DB::table('or_headers')->where('fund_no', $fund)->exists()) {
            return back()->with('error', 'Cannot delete a fund that has existing receipts.');
        }
        if (DB::table('account_codes')->where('fund_no', $fund)->exists()) {
            return back()->with('error', 'Cannot delete a fund that has account codes. Delete the codes first.');
        }
        $offices = DB::table('office_funds')->join('offices', 'offices.id', '=', 'office_funds.office_id')
            ->where('office_funds.fund_no', $fund)->where('offices.is_deleted', 0)->count();
        if ($offices > 0) {
            return back()->with('error', "Cannot delete a fund that is active for {$offices} office".($offices === 1 ? '' : 's').'. Remove it from those offices in Office Management first.');
        }

        // Rows of deleted offices no longer matter, but would block the delete.
        DB::table('office_funds')->where('fund_no', $fund)->delete();
        $row->delete();
        AuditEntry::record('record_delete', 'funds', $fund, ['fund_no' => $fund], null, $request->user()->username);

        return back()->with('status', 'Fund deleted.');
    }
}
