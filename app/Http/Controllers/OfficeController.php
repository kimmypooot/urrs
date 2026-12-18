<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AuditEntry;
use App\Services\OfficeFunds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Office management: the offices that issue receipts and which funds each may use.
 * Offices come from IMIS (Sync with IMIS on the Collecting Officers page), and people
 * are placed in one by IMIS (their unit code matches `imis_code`), so there is no
 * per-user assignment here and no "default" office.
 */
class OfficeController extends Controller
{
    public function index(): Response
    {
        $funds = DB::table('funds')->pluck('fund_desc', 'fund_no');
        $offices = DB::table('offices as o')->where('o.is_deleted', 0)->orderBy('o.office_name')
            ->select('o.id', 'o.office_name', 'o.imis_code', 'o.office_address', 'o.contact_details', 'o.status', 'o.is_test', 'o.funds_configured')
            ->selectRaw('(SELECT COUNT(*) FROM users u WHERE u.office_id = o.id) AS user_count')
            ->get();
        $byOffice = DB::table('office_funds')->orderBy('fund_no')->get(['office_id', 'fund_no', 'is_default'])->groupBy('office_id');

        $rows = $offices->map(function ($o) use ($byOffice) {
            $rowsOf = $byOffice->get($o->id, collect());
            // 'open' = never configured (every fund); 'configured'; 'none' = configured with no fund, so nothing can be issued.
            $setup = ! $o->funds_configured ? 'open' : ($rowsOf->isEmpty() ? 'none' : 'configured');

            return (array) $o + [
                'setup' => $setup,
                'is_test' => (bool) $o->is_test,
                'needs_details' => $o->office_address === 'N/A' || $o->contact_details === 'N/A',
                'fund_list' => $rowsOf->pluck('fund_no')->all(),
                'default_fund' => $rowsOf->firstWhere('is_default', 1)->fund_no ?? null,
            ];
        });

        return Inertia::render('Office/Index', [
            'offices' => $rows,
            'fundNames' => $funds,
            'attention' => ['open' => $rows->where('setup', 'open')->count(), 'none' => $rows->where('setup', 'none')->where('status', 'active')->count()],
            'unassigned' => DB::table('users')->whereNull('office_id')->where('role', '<>', UserRole::Administrator->value)->count(),
        ]);
    }

    public function show(int $office): Response
    {
        $row = $this->find($office);

        return Inertia::render('Office/Show', [
            'office' => $row,
            'config' => OfficeFunds::configOf($office),
            'fundNames' => DB::table('funds')->pluck('fund_desc', 'fund_no'),
            'users' => DB::table('users')->where('office_id', $office)->orderBy('name')->get(['username', 'name', 'position', 'role']),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(int $office): Response
    {
        return $this->form($this->find($office));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $office): RedirectResponse
    {
        $this->find($office);

        return $this->save($request, $office);
    }

    public function destroy(Request $request, int $office): RedirectResponse
    {
        $row = $this->find($office);

        if (DB::table('or_headers')->where('office_id', $office)->exists()) {
            return back()->with('error', 'This office has issued receipts, so it cannot be deleted. Set it to Inactive instead.');
        }
        if (($n = DB::table('users')->where('office_id', $office)->count()) > 0) {
            return back()->with('error', "{$n} user".($n === 1 ? ' is' : 's are').' assigned to this office. Change their unit in IMIS before deleting it.');
        }

        // Kept (receipts name it), but its IMIS code is freed for another office.
        DB::table('offices')->where('id', $office)->update(['is_deleted' => 1, 'imis_code' => null]);
        AuditEntry::record('record_delete', 'offices', (string) $office, (array) $row, null, $request->user()->username);

        return to_route('office.index')->with('status', 'Office deleted.');
    }

    private function form(?object $office): Response
    {
        $saved = $office ? OfficeFunds::configOf($office->id) : ['configured' => false, 'funds' => [], 'default' => null];

        return Inertia::render('Office/Form', [
            'office' => $office,
            'values' => [
                'office_name' => $office->office_name ?? '',
                'imis_code' => $office->imis_code ?? '',
                'office_address' => $office->office_address ?? '',
                'contact_details' => $office->contact_details ?? '',
                'status' => $office->status ?? 'active',
                'is_test' => (bool) ($office->is_test ?? false),
                'fund_mode' => (! $office || $saved['configured']) ? 'selected' : 'all',
                'funds' => $saved['funds'],
                'default_fund' => $saved['default'] ?? OfficeFunds::NO_DEFAULT,
            ],
            'funds' => DB::table('funds')->orderBy('fund_no')->get(['fund_no', 'fund_desc']),
            'userCount' => $office ? DB::table('users')->where('office_id', $office->id)->count() : 0,
        ]);
    }

    private function save(Request $request, ?int $id): RedirectResponse
    {
        $data = $request->validate([
            'office_name' => ['required', 'string', 'max:200'],
            'imis_code' => [$id ? 'nullable' : 'required', 'string', 'max:20', Rule::unique('offices', 'imis_code')->ignore($id)],
            'office_address' => ['required', 'string', 'max:500'],
            'contact_details' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'is_test' => ['boolean'],
            'fund_mode' => ['required', Rule::in(['all', 'selected'])],
            'funds' => ['array'],
            'funds.*' => ['string'],
            'default_fund' => ['nullable', 'string'],
        ], [
            'office_name.required' => 'Enter the office name.',
            'office_address.required' => 'Enter the office address.',
            'contact_details.required' => 'Enter contact details, or N/A if there are none.',
            'imis_code.unique' => 'Another office already uses this IMIS code.',
            'imis_code.required' => 'Enter the IMIS unit code. It links the office to IMIS.',
        ]);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);

        $errors = [];
        $name = mb_strtolower($data['office_name']);
        if (DB::table('offices')->where('is_deleted', 0)->where('id', '<>', $id ?? 0)->whereRaw('LOWER(TRIM(office_name)) = ?', [$name])->exists()) {
            $errors['office_name'] = 'Another office already uses this name. Office names must be unique.';
        }
        if ($id && ($kept = DB::table('offices')->where('id', $id)->value('imis_code')) && (($data['imis_code'] ?? '') !== $kept)) {
            $errors['imis_code'] = 'The IMIS code links this office to IMIS and cannot be changed.';
        }
        $valid = OfficeFunds::validateConfig($data['fund_mode'], $data['funds'] ?? [], $data['default_fund'] ?? null, DB::table('funds')->pluck('fund_no')->all());
        if ($errors += $valid['errors']) {
            return back()->withErrors($errors)->withInput();
        }

        $by = $request->user()->username;
        $row = ['office_name' => $data['office_name'], 'imis_code' => ($data['imis_code'] ?? '') ?: null, 'office_address' => $data['office_address'], 'contact_details' => $data['contact_details'], 'status' => $data['status'], 'is_test' => (bool) ($data['is_test'] ?? false)];
        $before = $id ? ((array) DB::table('offices')->find($id)) + ['fund_config' => OfficeFunds::configOf($id)] : null;

        $id = DB::transaction(function () use ($id, $row, $valid, $by) {
            if ($id) {
                DB::table('offices')->where('id', $id)->update($row);
            } else {
                $id = DB::table('offices')->insertGetId($row + ['created_by' => $by]);
            }
            OfficeFunds::save($id, $valid, $by);

            return $id;
        });
        AuditEntry::record($before ? 'record_edit' : 'record_add', 'offices', (string) $id, $before, $row + ['fund_config' => ['configured' => $valid['configured'], 'funds' => $valid['funds'], 'default' => $valid['default']]], $by);

        return to_route('office.show', $id)->with('status', ($before ? 'Office saved' : 'Office added').": {$row['office_name']}.");
    }

    private function find(int $id): object
    {
        $row = DB::table('offices')->where('id', $id)->where('is_deleted', 0)->first();
        abort_unless($row, 404);

        return $row;
    }
}
