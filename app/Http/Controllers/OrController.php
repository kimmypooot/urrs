<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMode;
use App\Enums\UserRole;
use App\Exceptions\OrRefused;
use App\Exceptions\ReceiptReported;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Services\OfficeFunds;
use App\Services\OrDeletions;
use App\Services\OrInventory;
use App\Services\OrLowAlert;
use App\Services\OrNumbers;
use App\Services\OrService;
use App\Services\ReportedReceipt;
use App\Support\OfficeScope;
use App\Support\OrPrintHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrController extends Controller
{
    private const PAGE_SIZES = [15, 25, 50, 100];

    /** Every receipt on record, newest first. */
    public function index(Request $request): Response
    {
        return Inertia::render('Or/Index', $this->listProps($request) + ['issue' => null]);
    }

    /** @return array<string, mixed> */
    private function listProps(Request $request): array
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'fund_no' => ['nullable', 'string', 'max:5'],
            // Read by OfficeScope for the roles that see every office (0 means all of them).
            'office_id' => ['nullable', 'integer', 'min:0'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'in:'.implode(',', self::PAGE_SIZES)],
        ]);

        $offices = OfficeScope::seesAllOffices() ? DB::table('offices')->pluck('office_name', 'id') : collect();

        $receipts = OrHeader::query()
            ->active()
            ->filter($filters)
            ->with([
                'fund:fund_no,fund_desc',
                // The fee descriptions of the page's receipts, in one query.
                'items' => fn ($query) => $query->select('id', 'header_id', 'descript')
                    ->where('is_deleted', 0)->whereNotNull('descript')->where('descript', '<>', ''),
            ])
            ->orderByDesc('or_date')
            ->orderByDesc('or_no')
            ->paginate($filters['per_page'] ?? self::PAGE_SIZES[0])
            ->withQueryString()
            ->through(fn (OrHeader $or) => [
                'id' => $or->id,
                'office' => $offices[$or->office_id] ?? null,
                'or_no' => $or->or_no,
                'or_date' => $or->or_date->toDateString(),
                'date_modified' => $or->or_date_modified,
                'payor' => $or->payor,
                'fund_no' => $or->fund_no,
                'fund_desc' => $or->fund->fund_desc,
                'descriptions' => $or->items->pluck('descript')->map(fn ($text) => preg_replace('/\s+/', ' ', trim($text)))->unique()->sort()->values(),
                'payment' => $or->trans_type->shortLabel(),
                'payment_tone' => $or->trans_type->tone(),
                'total' => $or->total,
                'cancelled' => $or->is_cancelled,
            ]);

        return [
            'receipts' => $receipts,
            'filters' => $filters,
            'canSeeDeleted' => $request->user()->can('or.delete'),
            'funds' => Fund::orderBy('fund_no')->get(['fund_no', 'fund_desc'])
                ->map(fn (Fund $fund) => ['value' => $fund->fund_no, 'label' => "{$fund->fund_no} — {$fund->fund_desc}"]),
        ];
    }

    /** One receipt, read-only: its lines, participants and print history. */
    public function show(Request $request, OrHeader $or): Response
    {
        $or->load(['items' => fn ($query) => $query->orderBy('id'), 'payees' => fn ($query) => $query->whereRaw("TRIM(payee_name) <> ''")->orderBy('seq'), 'legacyImport.batch']);

        // An imported or removed receipt is history: nothing can be done to it.
        $open = ! $or->legacyImport && ! $or->is_deleted;

        $deletion = ['approval' => $open && OrDeletions::needsApproval($or), 'pending' => $open && OrDeletions::pendingFor($or)];

        $issuer = User::where('username', $or->created_by)->value('name');

        return Inertia::render('Or/Show', [
            'or' => [
                'id' => $or->id,
                'or_no' => $or->or_no,
                'or_date' => $or->or_date->format('F d, Y'),
                'date_modified' => $or->or_date_modified,
                'agency' => $or->agency,
                'fund' => $or->fund_no.' — '.$or->fund_desc,
                'payor' => $or->payor,
                'collecting_officer' => $or->col_off,
                'issued_by' => $issuer ? Str::title(Str::lower($issuer)) : $or->created_by,
                'issued_at' => $or->created_at->format('m/d/Y h:i A'),
                'payment' => $or->trans_type->label(),
                'payment_tone' => $or->trans_type->tone(),
                'payment_details' => $or->paymentDetails(),
                'total' => $or->total,
                'cancelled' => $or->is_cancelled ? ['by' => $or->cancelled_by, 'at' => $or->cancelled_at?->format('m/d/Y h:i A'), 'reason' => $or->cancel_reason] : null,
                'deleted' => $or->is_deleted ? ['by' => $or->deleted_by, 'at' => $or->deleted_at?->format('m/d/Y h:i A'), 'reason' => $or->delete_reason] : null,
                'imported' => $or->legacyImport ? ['batch' => $or->legacyImport->batch->batch_code, 'at' => $or->legacyImport->imported_at->format('m/d/Y h:i A')] : null,
                'items' => $or->items->map(fn ($item) => ['id' => $item->id, 'code' => $item->code, 'nature' => $item->nature, 'descript' => $item->descript, 'amount' => $item->amount])->all(),
                'payees' => $or->payees->pluck('payee_name')->all(),
            ],
            'actions' => [
                'print' => $open,
                'edit' => $open && $request->user()->can('or.edit') && ! $or->is_cancelled,
                'cancel' => $open && $request->user()->can('or.cancel') && ! $or->is_cancelled,
                'delete' => $open && $request->user()->can('or.delete') && ! $or->is_cancelled && ! $deletion['pending'],
            ],
            'deletion' => $deletion,
            'reported' => $open && ! $or->is_cancelled ? ReportedReceipt::reports($or->office_id, $or->or_date->toDateString(), (string) $or->fund_no) : [],
            'print' => ['state' => OrPrintHistory::state($or), 'rows' => OrPrintHistory::rows($or)],
        ]);
    }

    public function cancel(Request $request, OrHeader $or, OrService $service): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        try {
            $service->cancel($or, $reason, $request->user()->username);
        } catch (OrRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'OR cancelled successfully.');
    }

    public function destroy(Request $request, OrHeader $or, OrService $service, OrDeletions $deletions): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        try {
            if (OrDeletions::needsApproval($or)) {
                $deletions->ask($or, $reason, $request->user()->username);

                return back()->with('status', "OR #{$or->or_no} belongs to a used-up OR number range, so deleting it was sent for approval by a bonded officer, under Deleted receipts. The receipt stays until then.");
            }
            $orNo = $service->delete($or, $reason, $request->user()->username);
        } catch (OrRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route('or.index')->with('status', "OR #{$orNo} deleted. Number returned to the recycled pool.");
    }

    /** The receipts list with the issue form open over it, as a dialog. */
    public function create(Request $request): Response
    {
        $this->actingOffice($request);

        return Inertia::render('Or/Index', $this->listProps($request) + ['issue' => $this->issueContext($request)]);
    }

    /**
     * The next number, the funds the person may use, and what the issue form needs.
     *
     * @return array<string, mixed>
     */
    private function issueContext(Request $request): array
    {
        $ctx = OfficeFunds::forUser($request->user());
        $ctx['blocked'] ??= OrService::needsOffice();
        $settings = DB::table('settings')->where('setting_key', OfficeScope::settingKey('signatory_approved_by'))->pluck('setting_value', 'setting_key');

        return [
            'next' => $ctx['blocked'] === null ? OrNumbers::peek() : null,
            'blocked' => $ctx['blocked'],
            // What the form may promise when no reply comes back.
            'safeToResend' => OrService::knowsForms(),
            // The office the receipt is numbered and filed under: always the person's own, whatever the header picker shows.
            'issuingFor' => ($id = OfficeScope::ownerId()) ? DB::table('offices')->where('id', $id)->value('office_name') : null,
            // Only an administrator chooses; the test office is marked so it is never taken for a real one.
            'officeChoices' => $request->user()->role === UserRole::Administrator
                ? DB::table('offices')->where('is_deleted', 0)->where('status', 'active')->orderBy('office_name')->get(['id', 'office_name', 'is_test'])
                    ->map(fn ($o) => ['value' => $o->id, 'label' => $o->office_name.($o->is_test ? ' (TEST)' : ''), 'test' => (bool) $o->is_test])->all()
                : null,
            'officeId' => OfficeScope::ownerId(),
            'ownOfficeId' => $request->user()->office_id,
            'office' => $ctx['restricted'] ? $ctx['office']['name'] ?? null : null,
            'funds' => collect($ctx['funds'])->map(fn ($f) => ['fund_no' => $f['fund_no'], 'label' => "{$f['fund_no']} — {$f['fund_desc']}"])->values()->all(),
            'defaultFund' => $ctx['default'],
            'today' => now()->toDateString(),
            'colOff' => mb_strtoupper((string) ($settings[OfficeScope::settingKey('signatory_approved_by')] ?? '')),
            'modes' => collect(PaymentMode::cases())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()])->all(),
            'signatories' => $this->bondedOfficers(),
            'canManageRanges' => $request->user()->can('maintenance.or-ranges'),
            'inventory' => OrInventory::forClient($inventory = OrInventory::snapshot()),
            'lowAlert' => OrLowAlert::state($request->user()->username, $inventory),
        ] + $this->pastEntries();
    }

    /**
     * Banks and participant names already on this office's receipts, most used first, to pick from.
     *
     * @return array{banks: list<string>, payeeNames: list<string>}
     */
    private function pastEntries(): array
    {
        $banks = OfficeScope::table('or_headers')->whereNotNull('chk_bank')->where('chk_bank', '<>', '')
            ->groupBy('chk_bank')->orderByRaw('COUNT(*) DESC')->limit(200)->pluck('chk_bank');
        $names = OfficeScope::apply(DB::table('or_payees as p')->join('or_headers', 'or_headers.id', '=', 'p.header_id'), 'or_headers.office_id')
            ->whereRaw("TRIM(p.payee_name) <> ''")->groupBy('p.payee_name')->orderByRaw('COUNT(*) DESC')->limit(500)->pluck('p.payee_name');

        return ['banks' => $banks->all(), 'payeeNames' => $names->all()];
    }

    /**
     * The names that may appear as collecting officer: the office's bonded signatories, never someone who holds
     * the Alternate Cashier role there (even if their signatory entry is still ticked as bonded).
     *
     * @return list<string>
     */
    private function bondedOfficers(): array
    {
        $alternates = DB::table('users')->where('role', UserRole::AlternateCashier->value)->where('office_id', OfficeScope::ownerId())
            ->pluck('name')->map(fn ($n) => mb_strtoupper(trim($n)))->all();

        return OfficeScope::own('signatories')->where('is_active', 1)->where('is_bonded', 1)->orderBy('id')->pluck('signat_name')
            ->reject(fn ($n) => in_array(mb_strtoupper(trim($n)), $alternates, true))->values()->all();
    }

    /** An Alternate Cashier cannot sign: the collecting officer named must be one of the office's bonded signatories. */
    private function unbondedOfficer(Request $request, string $name): ?RedirectResponse
    {
        if ($request->user()->role !== UserRole::AlternateCashier) {
            return null;
        }
        $bonded = array_map(fn ($n) => mb_strtoupper(trim($n)), $this->bondedOfficers());

        return in_array(mb_strtoupper(trim($name)), $bonded, true) ? null : back()->withErrors(['col_off' => 'Choose a bonded collecting officer of your office; an Alternate Cashier cannot be named.']);
    }

    /** An administrator may issue for any active office, or the test office: the numbering follows it for this request. */
    private function actingOffice(Request $request): void
    {
        $id = (int) $request->input('office_id');
        if ($id > 0 && $request->user()->role === UserRole::Administrator
            && DB::table('offices')->where('id', $id)->where('is_deleted', 0)->where('status', 'active')->exists()) {
            OfficeScope::actAs($id);
        }
    }

    /** "OK, I understand" on the low-number pop-up. */
    public function acknowledgeLow(Request $request): RedirectResponse
    {
        $d = $request->validate(['range_id' => ['required', 'integer'], 'mark' => ['required', 'integer', 'min:0'], 'remaining' => ['nullable', 'integer', 'min:0']]);
        OrLowAlert::acknowledge($request->user()->username, (int) $d['range_id'], (int) $d['mark'], isset($d['remaining']) ? (int) $d['remaining'] : null);

        return back();
    }

    public function store(Request $request, OrService $service): RedirectResponse
    {
        $this->actingOffice($request);

        // A blank OR number means "the next one", unless the person unlocked the box to type one; a typed one is a manual override.
        $input = $request->validate(['request_uid' => ['nullable', 'string', 'regex:/^[a-f0-9]{32}$/'], 'or_no_manual' => ['boolean'], 'or_no' => ['nullable', 'required_if_accepted:or_no_manual', 'string', 'max:10']] + $this->receiptRules(),
            ['or_no.required_if_accepted' => 'Type the OR number, or choose Use Automatic Number.'] + self::RECEIPT_MESSAGES);

        if ($refused = $this->unbondedOfficer($request, (string) $input['col_off'])) {
            return $refused;
        }

        try {
            $or = $service->issue($input, $request->user());
        } catch (OrRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route('or.show', $or)->with('status', $or->wasRecentlyCreated ? 'Official Receipt issued successfully.'
            : "OR #{$or->or_no} was already issued from this form, so no second receipt was made. Check that it matches what you entered.");
    }

    /** The edit form: the receipt as saved, and what the form needs to change it. */
    public function edit(Request $request, OrHeader $or): Response|RedirectResponse
    {
        if ($or->is_deleted || $or->legacyImport) {
            return to_route('or.show', $or)->with('error', 'This receipt was imported from the legacy OR system. Imported receipts are read-only: they cannot be edited, cancelled, deleted or printed in URRS. Nothing was changed.');
        }
        if ($or->is_cancelled) {
            return to_route('or.show', $or)->with('error', 'A cancelled OR cannot be edited.');
        }

        $or->load(['items' => fn ($query) => $query->orderBy('id'), 'payees' => fn ($query) => $query->whereRaw("TRIM(payee_name) <> ''")->orderBy('seq')]);

        // The receipt keeps its own fund even when that fund is no longer active
        // for the editor's office; it can only be changed to one that is.
        $ctx = OfficeFunds::forUser($request->user());
        $funds = collect(Fund::orderBy('fund_no')->get(['fund_no', 'fund_desc']))
            ->filter(fn ($f) => $f->fund_no === $or->fund_no || OfficeFunds::allows($ctx, $f->fund_no))
            ->map(fn ($f) => ['fund_no' => $f->fund_no, 'label' => "{$f->fund_no} — {$f->fund_desc}"])
            ->values()->all();

        $presets = DB::table('preset_fees')->where('fund_no', $or->fund_no)->get()->keyBy('code');

        return Inertia::render('Or/Edit', $this->pastEntries() + [
            'or' => [
                'id' => $or->id,
                'or_no' => $or->or_no,
                'or_date' => $or->or_date->toDateString(),
                'fund_no' => $or->fund_no,
                'payor' => $or->payor,
                'col_off' => $or->col_off,
                'trans_type' => $or->trans_type->value,
                'chk_bank' => $or->chk_bank, 'chk_no' => $or->chk_no, 'chk_date' => $or->chk_date?->toDateString(),
                'mo_no' => $or->mo_no, 'mo_date' => $or->mo_date?->toDateString(),
                'lddap_no' => $or->lddap_no, 'lddap_date' => $or->lddap_date?->toDateString(),
                'eft_source' => $or->eft_source, 'eft_ref_no' => $or->eft_ref_no, 'eft_date' => $or->eft_date?->toDateString(),
                'items' => $or->items->map(fn ($item) => [
                    'code' => $item->code, 'nature' => $item->nature, 'descript' => $item->descript ?? '',
                    'amount' => $item->amount, 'origin' => $item->origin,
                    'qty' => $this->copiesOf($item, $presets[$item->code] ?? null),
                ])->all(),
                'payees' => $or->payees->pluck('payee_name')->all(),
            ],
            'funds' => $funds,
            'modes' => collect(PaymentMode::cases())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()])->all(),
            'signatories' => $this->bondedOfficers(),
            'today' => now()->toDateString(),
            'reported' => ReportedReceipt::reports($or->office_id, $or->or_date->toDateString(), (string) $or->fund_no),
        ]);
    }

    public function update(Request $request, OrHeader $or, OrService $service): RedirectResponse
    {
        $input = $request->validate(['or_no' => ['required', 'string', 'max:10'], 'confirm_reported' => ['sometimes', 'boolean']] + $this->receiptRules(), self::RECEIPT_MESSAGES);

        if ($refused = $this->unbondedOfficer($request, (string) $input['col_off'])) {
            return $refused;
        }

        try {
            $orNo = $service->update($or, $input, $request->user());
        } catch (ReceiptReported $e) {
            return back()->withErrors(['reported' => $e->getMessage()]);   // the page asks, then sends it again with confirm_reported
        } catch (OrRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return to_route('or.show', $or)->with('status', "OR #{$orNo} updated successfully.");
    }

    private const RECEIPT_MESSAGES = ['or_date.before_or_equal' => 'The OR date cannot be after today.'];

    /** The rules both forms share: the receipt as the person fills it in. */
    private function receiptRules(): array
    {
        return [
            'or_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'fund_no' => ['required', 'string', 'max:5'],
            'payor' => ['required', 'string', 'max:100'],
            'col_off' => ['required', 'string', 'max:100'],
            'trans_type' => ['required', Rule::in([1, 2, 3, 4, 5])],
            'chk_bank' => ['nullable', 'string', 'max:10'], 'chk_no' => ['nullable', 'string', 'max:15'], 'chk_date' => ['nullable', 'date_format:Y-m-d'],
            'mo_no' => ['nullable', 'string', 'max:15'], 'mo_date' => ['nullable', 'date_format:Y-m-d'],
            'lddap_no' => ['nullable', 'string', 'max:30'], 'lddap_date' => ['nullable', 'date_format:Y-m-d'],
            'eft_source' => ['nullable', 'string', 'max:50'], 'eft_ref_no' => ['nullable', 'string', 'max:50'], 'eft_date' => ['nullable', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.code' => ['nullable', 'string', 'max:20'],
            'items.*.nature' => ['nullable', 'string', 'max:75'],
            'items.*.descript' => ['nullable', 'string', 'max:500'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'items.*.origin' => ['nullable', Rule::in(['user', 'system'])],
            'items.*.qty' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'payees' => ['nullable', 'array', 'max:200'],
            'payees.*' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** The account codes of a fund with their preset fees: what the line picker offers. */
    public function codes(Request $request): JsonResponse
    {
        $fundNo = (string) $request->validate(['fund_no' => ['required', 'string', 'max:5']])['fund_no'];

        return response()->json(DB::table('account_codes as ac')
            ->leftJoin('preset_fees as pf', fn ($j) => $j->on('pf.fund_no', 'ac.fund_no')->on('pf.code', 'ac.code'))
            ->where('ac.fund_no', $fundNo)->orderBy('ac.code')
            ->get(['ac.code', 'ac.nature', DB::raw("COALESCE(pf.shrt_desc, '') AS shrt_desc"), DB::raw("COALESCE(NULLIF(pf.or_description, ''), pf.shrt_desc, '') AS descript"), DB::raw('COALESCE(pf.amount, 0) AS price'), DB::raw('COALESCE(pf.need_payee, 0) AS need_payee'), DB::raw('COALESCE(pf.allow_multiple_copies, 1) AS multi')])
            ->map(fn ($c) => ['code' => $c->code, 'nature' => $c->nature, 'shrt_desc' => $c->shrt_desc, 'descript' => $c->descript, 'price' => (float) $c->price, 'need_payee' => (bool) $c->need_payee, 'multi' => (bool) $c->multi])->all());
    }

    /** How many copies a saved line was for: the "(N copies)" in its description, else its amount over the preset price when that divides exactly. */
    private function copiesOf(object $item, ?object $preset): int
    {
        if (preg_match('/\((\d+) cop(?:y|ies)\)$/', (string) $item->descript, $m)) {
            return max(1, (int) $m[1]);
        }
        if ($preset && (float) $preset->amount > 0 && (float) $item->amount > 0) {
            $n = (int) round((float) $item->amount / (float) $preset->amount);
            if ($n >= 1 && abs($n * (float) $preset->amount - (float) $item->amount) < 0.005) {
                return $n;
            }
        }

        return 1;
    }
}
