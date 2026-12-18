<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\AuditEntry;
use App\Services\AdditionalFees;
use App\Services\Classifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Preset fees: the picker entries on the receipt form (label, amount, and what they bring along). */
class PresetFeeController extends Controller
{
    public function index(Request $request): Response
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'fund_no' => ['nullable', 'string', 'max:5'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
            'prefill_fund' => ['nullable', 'string', 'max:5'],
            'prefill_code' => ['nullable', 'string', 'max:20'],
        ]);

        $fees = DB::table('preset_fees as pf')
            ->join('account_codes as ac', fn ($j) => $j->on('ac.fund_no', '=', 'pf.fund_no')->on('ac.code', '=', 'pf.code'))
            ->leftJoin('collection_categories as cc', 'cc.id', '=', 'ac.category_id')
            ->leftJoin('collection_subcategories as cs', 'cs.id', '=', 'ac.subcategory_id')
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('pf.shrt_desc', 'like', "%{$s}%")->orWhere('pf.code', 'like', "%{$s}%")->orWhere('ac.nature', 'like', "%{$s}%")))
            ->when($f['fund_no'] ?? null, fn ($q, $fund) => $q->where('pf.fund_no', $fund))
            ->orderBy('pf.fund_no')->orderBy('pf.code')
            ->select('pf.fund_no', 'pf.code', 'pf.shrt_desc', 'pf.amount', 'pf.need_payee', 'pf.with_legal_research', 'pf.with_photo_capture', 'pf.allow_multiple_copies', 'ac.nature', 'ac.category_id', 'ac.subcategory_id', 'cc.name as category', 'cs.name as subcategory')
            ->paginate($f['per_page'] ?? 25)->withQueryString();

        return Inertia::render('Maintenance/Fees', [
            'fees' => $fees,
            'filters' => collect($f)->only('search', 'fund_no', 'per_page')->all(),
            'funds' => DB::table('funds')->orderBy('fund_no')->get(['fund_no', 'fund_desc']),
            // Every account code, for the Add window's code list (one with a fee already is updated, not duplicated).
            'codes' => DB::table('account_codes')->orderBy('fund_no')->orderBy('code')->get(['fund_no', 'code', 'nature', 'category_id', 'subcategory_id']),
            'categories' => Classifications::categories(),
            'subcategories' => Classifications::subcategories(),
            'additionalFund' => AdditionalFees::FUND,
            'prefill' => isset($f['prefill_fund'], $f['prefill_code']) ? ['fund_no' => $f['prefill_fund'], 'code' => $f['prefill_code']] : null,
        ]);
    }

    /** Adds a fee; one that already exists for the code is updated instead. */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $key = "{$data['fund_no']}:{$data['code']}";
        $by = $request->user()->username;

        if (! DB::table('account_codes')->where('fund_no', $data['fund_no'])->where('code', $data['code'])->exists()) {
            return back()->withErrors(['code' => 'Account code does not exist for this fund.']);
        }
        if ($error = Classifications::validatePair($data['category_id'], $data['subcategory_id'])) {
            return back()->withErrors(['category_id' => $error]);
        }

        $fee = collect($data)->only('shrt_desc', 'amount', 'need_payee', 'with_legal_research', 'with_photo_capture', 'allow_multiple_copies')->all();
        $exists = DB::table('preset_fees')->where('fund_no', $data['fund_no'])->where('code', $data['code'])->exists();

        DB::transaction(function () use ($data, $fee) {
            DB::table('preset_fees')->updateOrInsert(['fund_no' => $data['fund_no'], 'code' => $data['code']], $fee);
            // The classification lives on the account code, so codes without a fee are still classified.
            DB::table('account_codes')->where('fund_no', $data['fund_no'])->where('code', $data['code'])
                ->update(['category_id' => $data['category_id'], 'subcategory_id' => $data['subcategory_id']]);
        });
        AuditEntry::record($exists ? 'record_update' : 'record_add', 'preset_fees', $key, null, $fee, $by);

        return back()->with('status', $exists ? "Preset fee for {$data['code']} updated successfully." : 'Preset fee added.');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $this->validated($request, false);
        $key = "{$data['fund_no']}:{$data['code']}";
        $old = DB::table('preset_fees')->where('fund_no', $data['fund_no'])->where('code', $data['code'])->first();
        abort_unless($old, 404);

        if ($error = Classifications::validatePair($data['category_id'], $data['subcategory_id'])) {
            return back()->withErrors(['category_id' => $error]);
        }

        $fee = collect($data)->only('shrt_desc', 'amount', 'need_payee', 'with_legal_research', 'with_photo_capture', 'allow_multiple_copies')->all();
        DB::transaction(function () use ($data, $fee) {
            DB::table('preset_fees')->where('fund_no', $data['fund_no'])->where('code', $data['code'])->update($fee);
            // Also the code's description, as printed on receipts.
            DB::table('account_codes')->where('fund_no', $data['fund_no'])->where('code', $data['code'])
                ->update(['nature' => $data['nature'], 'category_id' => $data['category_id'], 'subcategory_id' => $data['subcategory_id']]);
        });
        AuditEntry::record('record_edit', 'preset_fees', $key, (array) $old, $fee + ['nature' => $data['nature'], 'category_id' => $data['category_id'], 'subcategory_id' => $data['subcategory_id']], $request->user()->username);

        return back()->with('status', 'Preset fee updated.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $key = $request->validate(['fund_no' => ['required', 'string'], 'code' => ['required', 'string']]);
        DB::table('preset_fees')->where('fund_no', $key['fund_no'])->where('code', $key['code'])->delete();
        AuditEntry::record('record_delete', 'preset_fees', "{$key['fund_no']}:{$key['code']}", $key, null, $request->user()->username);

        return back()->with('status', 'Preset fee deleted.');
    }

    /** The form's fields, with the flags only fund 02 may carry cleared elsewhere. */
    private function validated(Request $request, bool $adding): array
    {
        $data = $request->validate([
            'fund_no' => ['required', 'string', 'max:5'],
            'code' => ['required', 'string', 'max:20'],
            'nature' => [$adding ? 'nullable' : 'required', 'string', 'max:75'],
            'shrt_desc' => ['required', 'string', 'max:30'],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'need_payee' => ['boolean'],
            'allow_multiple_copies' => ['boolean'],
            'with_legal_research' => ['boolean'],
            'with_photo_capture' => ['boolean'],
            'category_id' => ['nullable', 'integer'],
            'subcategory_id' => ['nullable', 'integer'],
        ]);

        foreach (['need_payee', 'allow_multiple_copies', 'with_legal_research', 'with_photo_capture'] as $flag) {
            $data[$flag] = (int) ($data[$flag] ?? ($flag === 'allow_multiple_copies' ? 1 : 0));
        }
        // Legal Research and Photo Capture exist only under fund 02: a crafted request cannot set them elsewhere.
        if ($data['fund_no'] !== AdditionalFees::FUND) {
            $data['with_legal_research'] = $data['with_photo_capture'] = 0;
        }
        $data['shrt_desc'] = trim($data['shrt_desc']);
        $data['category_id'] ??= null;
        $data['subcategory_id'] ??= null;

        return $data;
    }
}
