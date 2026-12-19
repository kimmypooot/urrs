<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\AuditEntry;
use App\Services\AccountCodeSeries;
use App\Services\Classifications;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Account codes: the "nature of collection" lines a receipt is made of, each filed under a classification. */
class AccountCodeController extends Controller
{
    public function index(Request $request): Response
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'fund_no' => ['nullable', 'string', 'max:5'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ]);

        $codes = DB::table('account_codes as ac')
            ->join('funds as f', 'f.fund_no', '=', 'ac.fund_no')
            ->leftJoin('collection_categories as cc', 'cc.id', '=', 'ac.category_id')
            ->leftJoin('collection_subcategories as cs', 'cs.id', '=', 'ac.subcategory_id')
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('ac.code', 'like', "%{$s}%")->orWhere('ac.nature', 'like', "%{$s}%")->orWhere('f.fund_desc', 'like', "%{$s}%")))
            ->when($f['fund_no'] ?? null, fn ($q, $fund) => $q->where('ac.fund_no', $fund))
            ->orderBy('ac.fund_no')->orderBy('ac.code')
            ->select('ac.fund_no', 'ac.code', 'ac.nature', 'ac.category_id', 'ac.subcategory_id', 'f.fund_desc', 'cc.name as category', 'cs.name as subcategory')
            ->selectRaw('EXISTS (SELECT 1 FROM preset_fees pf WHERE pf.fund_no = ac.fund_no AND pf.code = ac.code) AS has_fee')
            ->paginate($f['per_page'] ?? 25)->withQueryString();

        return Inertia::render('Maintenance/Codes', [
            'codes' => $codes,
            'filters' => $f,
            'funds' => DB::table('funds')->orderBy('fund_no')->get(['fund_no', 'fund_desc']),
            'categories' => Classifications::categories(),
            'subcategories' => Classifications::subcategories(),
            // The natures on file, for the Add window, and the next code of each numbered series.
            'natures' => DB::table('account_codes')->groupBy('fund_no', 'nature')->orderBy('fund_no')->orderBy('code')
                ->get(['fund_no', 'nature', DB::raw('MIN(code) AS code'), DB::raw('COUNT(*) AS codes')]),
            'series' => AccountCodeSeries::all(),
            'canFees' => $request->user()->can('maintenance.fees'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fund_no' => ['required', 'exists:funds,fund_no'],
            'code' => ['required', 'string', 'max:20'],
            'nature' => ['required', 'string', 'max:75'],
            'category_id' => ['nullable', 'integer'],
            'subcategory_id' => ['nullable', 'integer'],
        ]);
        $data['code'] = strtoupper(trim($data['code']));
        $data['nature'] = trim($data['nature']);

        $series = AccountCodeSeries::find($data['fund_no'], $data['nature']);
        if (! $series && DB::table('account_codes')->where('fund_no', $data['fund_no'])->where('code', $data['code'])->exists()) {
            return back()->withErrors(['code' => 'Code already exists for this fund.']);
        }
        if ($error = Classifications::validatePair($data['category_id'] ?? null, $data['subcategory_id'] ?? null)) {
            return back()->withErrors(['category_id' => $error]);
        }

        try {
            $refused = DB::transaction(function () use ($data, $series, $request) {
                if ($series) {
                    // The code of a numbered series is not the person's to choose: only its next one is saved.
                    $series = AccountCodeSeries::hold($series);
                    if (! $series) {
                        return 'The numbering of these codes has changed. Close this window and try again. Nothing was saved.';
                    }
                    if ($why = AccountCodeSeries::refusal($series, $data['code'])) {
                        return $why;
                    }
                    $data['nature'] = $series['nature'];
                }
                DB::table('account_codes')->insert($data + ['category_id' => null, 'subcategory_id' => null]);
                AuditEntry::record('record_add', 'account_codes', "{$data['fund_no']}:{$data['code']}", null, $data, $request->user()->username);

                return null;
            });
        } catch (UniqueConstraintViolationException) {
            $refused = 'Code already exists for this fund.';
        }
        if ($refused) {
            return back()->withErrors(['code' => $refused]);
        }

        return back()->with('status', 'Account code added.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fund_no' => ['required', 'string'],
            'code' => ['required', 'string'],
            'nature' => ['required', 'string', 'max:75'],
            'category_id' => ['nullable', 'integer'],
            'subcategory_id' => ['nullable', 'integer'],
        ]);
        $row = DB::table('account_codes')->where('fund_no', $data['fund_no'])->where('code', $data['code'])->first();
        abort_unless($row, 404);

        if ($error = Classifications::validatePair($data['category_id'] ?? null, $data['subcategory_id'] ?? null)) {
            return back()->withErrors(['category_id' => $error]);
        }

        // The nature and the classification are written in one statement, so a failure cannot leave one changed.
        $new = ['nature' => trim($data['nature']), 'category_id' => $data['category_id'] ?? null, 'subcategory_id' => $data['subcategory_id'] ?? null];
        DB::table('account_codes')->where('fund_no', $data['fund_no'])->where('code', $data['code'])->update($new);
        AuditEntry::record('record_edit', 'account_codes', "{$data['fund_no']}:{$data['code']}", (array) $row, $new, $request->user()->username);

        return back()->with('status', 'Code updated.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $key = $request->validate(['fund_no' => ['required', 'string'], 'code' => ['required', 'string']]);
        $fund = $key['fund_no'];
        $code = $key['code'];

        if (DB::table('or_items')->where('fund_no', $fund)->where('code', $code)->exists()) {
            return back()->with('error', 'Cannot delete a code that has existing OR line items.');
        }

        $hadFee = DB::transaction(function () use ($fund, $code) {
            $fee = DB::table('preset_fees')->where('fund_no', $fund)->where('code', $code)->delete();
            DB::table('account_codes')->where('fund_no', $fund)->where('code', $code)->delete();

            return $fee > 0;
        });

        $by = $request->user()->username;
        if ($hadFee) {
            AuditEntry::record('record_delete', 'preset_fees', "{$fund}:{$code}", ['fund_no' => $fund, 'code' => $code, 'note' => 'cascade-deleted with account code'], null, $by);
        }
        AuditEntry::record('record_delete', 'account_codes', "{$fund}:{$code}", ['fund_no' => $fund, 'code' => $code], null, $by);

        return back()->with('status', 'Code deleted.'.($hadFee ? ' Associated preset fee also removed.' : ''));
    }
}
