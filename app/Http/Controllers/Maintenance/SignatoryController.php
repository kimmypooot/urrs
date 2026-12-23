<?php

namespace App\Http\Controllers\Maintenance;

use App\Http\Controllers\Controller;
use App\Models\AuditEntry;
use App\Services\ImisOfficers;
use App\Support\OfficeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Signatories: the people reports are prepared and approved by, and the defaults they print. */
class SignatoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Maintenance/Signatories', [
            'signatories' => OfficeScope::own('signatories')->where('is_active', 1)->orderBy('signat_name')->get(['id', 'signat_name', 'designation', 'is_bonded', 'is_head', 'imis_user_id']),
            'defaults' => [
                'prepared_by' => (string) DB::table('settings')->where('setting_key', OfficeScope::settingKey('signatory_prepared_by'))->value('setting_value'),
                'approved_by' => (string) DB::table('settings')->where('setting_key', OfficeScope::settingKey('signatory_approved_by'))->value('setting_value'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        OfficeScope::own('signatories')->insert($data + ['office_id' => OfficeScope::ownerId()]);
        AuditEntry::record('record_add', 'signatories', null, null, $data, $request->user()->username);

        return back()->with('status', 'Signatory added.');
    }

    /**
     * Pull the people of this office from IMIS: names and positions come from there, so only this office's own
     * staff are listed. A new person starts as not bonded; the office ticks the ones who are.
     */
    public function sync(Request $request, ImisOfficers $imis): RedirectResponse
    {
        $officeId = OfficeScope::ownerId();
        $code = $officeId ? DB::table('offices')->where('id', $officeId)->value('imis_code') : null;
        if (! $code) {
            return back()->with('error', 'Your account is not placed in an office that has an IMIS code, so there is nobody to pull.');
        }

        try {
            $staff = $imis->officeStaff($code);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $added = $updated = 0;
        DB::transaction(function () use ($staff, $officeId, &$added, &$updated) {
            OfficeScope::own('signatories')->update(['is_head' => 0]);
            foreach ($staff as $person) {
                $name = mb_strtoupper(trim((string) $person['name']));
                $fields = ['signat_name' => $name, 'designation' => (trim((string) $person['position']) ?: 'N/A').(($person['head_capacity'] ?? null) ? ' ('.$person['head_capacity'].')' : ''), 'imis_user_id' => $person['id'], 'is_active' => 1, 'is_head' => (int) ($person['is_head'] ?? false)];
                $row = OfficeScope::own('signatories')->where('imis_user_id', $person['id'])->first()
                    ?? OfficeScope::own('signatories')->whereNull('imis_user_id')->whereRaw('UPPER(TRIM(signat_name)) = ?', [$name])->first();
                if ($row) {
                    OfficeScope::own('signatories')->where('id', $row->id)->update($fields);
                    $updated++;
                } else {
                    DB::table('signatories')->insert($fields + ['is_bonded' => 0, 'office_id' => $officeId]);
                    $added++;
                }
            }
        });
        AuditEntry::record('record_edit', 'signatories', 'imis_sync', null, ['added' => $added, 'updated' => $updated], $request->user()->username);

        return back()->with('status', "Signatories synced from IMIS: {$added} added, {$updated} updated. Tick Bonded on the collecting officers.");
    }

    public function update(Request $request, int $signatory): RedirectResponse
    {
        $old = OfficeScope::own('signatories')->where('id', $signatory)->where('is_active', 1)->first();
        abort_unless($old, 404);
        $data = $this->validated($request);

        OfficeScope::own('signatories')->where('id', $signatory)->update($data);
        AuditEntry::record('record_edit', 'signatories', (string) $signatory, (array) $old, $data, $request->user()->username);

        return back()->with('status', 'Signatory updated.');
    }

    /** Removed from the lists, kept in the table (past reports still name them). */
    public function destroy(Request $request, int $signatory): RedirectResponse
    {
        abort_unless(OfficeScope::own('signatories')->where('id', $signatory)->where('is_active', 1)->exists(), 404);

        OfficeScope::own('signatories')->where('id', $signatory)->update(['is_active' => 0]);
        AuditEntry::record('record_delete', 'signatories', (string) $signatory, ['id' => $signatory], null, $request->user()->username);

        return back()->with('status', 'Signatory removed.');
    }

    /** The names reports print as Prepared by / Reviewed and approved by. */
    public function defaults(Request $request): RedirectResponse
    {
        $names = OfficeScope::own('signatories')->where('is_active', 1)->pluck('signat_name')->all();
        $data = $request->validate([
            'prepared_by' => ['nullable', 'string', 'max:150'],
            'approved_by' => ['nullable', 'string', 'max:150'],
        ]);
        foreach (['prepared_by', 'approved_by'] as $field) {
            if (($data[$field] ?? '') !== '' && ! in_array($data[$field], $names, true)) {
                return back()->withErrors([$field => 'Choose one of the signatories listed.']);
            }
            DB::table('settings')->upsert([['setting_key' => OfficeScope::settingKey("signatory_{$field}"), 'setting_value' => $data[$field] ?? '', 'updated_by' => $request->user()->username]], ['setting_key'], ['setting_value', 'updated_by']);
        }
        AuditEntry::record('settings_update', 'settings', 'default_signatories', null, null, $request->user()->username, null, OfficeScope::ownerId());

        return back()->with('status', 'Default signatories saved.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'signat_name' => ['required', 'string', 'max:150'],
            'designation' => ['required', 'string', 'max:150'],
            'is_bonded' => ['boolean'],
        ]);

        return array_map(fn ($v) => is_string($v) ? trim($v) : (int) $v, $data) + ['is_bonded' => 0];
    }
}
