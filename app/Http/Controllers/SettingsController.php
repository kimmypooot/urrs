<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Services\OrLowAlert;
use App\Support\Legacy\LegacyCutoff;
use App\Support\OfficeScope;
use App\Support\OfficeSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** System settings: the agency name, which is the region's, and each office's own alert thresholds, printer, print confirmation and legacy cutoff. */
class SettingsController extends Controller
{
    /** The office is the one picked in the header, else the person's own; null when there is neither. */
    public function index(): Response
    {
        $office = OfficeScope::settle();
        $v = $office === null ? OfficeSettings::DEFAULTS : OfficeSettings::all($office);

        return Inertia::render('Settings', [
            'office' => $office === null ? null : ['id' => $office, 'name' => DB::table('offices')->where('id', $office)->value('office_name')],
            'values' => [
                'agency_name' => (string) DB::table('settings')->where('setting_key', 'agency_name')->value('setting_value'),
                'low_or_number_alert' => (int) $v['low_or_number_alert'],
                'low_or_alert_frequency' => OrLowAlert::parseFrequency($v['low_or_alert_frequency']),
                'lx300_printer' => $v['lx300_printer'],
                'or_print_confirm' => trim($v['or_print_confirm']) !== '0',
                'legacy_cutoff_date' => LegacyCutoff::parse($v['legacy_cutoff_date']) ?? '',
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $office = OfficeScope::settle();
        $by = $request->user()->username;
        $agency = trim((string) ($request->validate(['agency_name' => ['nullable', 'string', 'max:255']])['agency_name'] ?? ''));
        if ($office === null) {
            $this->store(['agency_name' => $agency], $by);
            AuditEntry::record('record_edit', 'settings', null, null, ['agency_name' => $agency], $by);

            return back()->with('status', 'Agency name saved. The other settings belong to an office: choose one at the top of the page to change them.');
        }

        $input = $request->validate([
            'low_or_number_alert' => ['required', 'integer', 'between:1,999'],
            'low_or_alert_frequency' => ['required', 'integer', 'between:1,999'],
            // Letters, numbers, spaces and a UNC path only: the name reaches a print command.
            'lx300_printer' => ['nullable', 'string', 'max:260', 'regex:/^[A-Za-z0-9 _.\\\\\/\-]+$/'],
            'or_print_confirm' => ['required', 'boolean'],
            'legacy_cutoff_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'low_or_number_alert.between' => 'Low OR Number Alert Threshold must be a whole number from 1 to 999.',
            'low_or_alert_frequency.between' => 'Low OR Number Alert Frequency must be a whole number from 1 to 999.',
            'lx300_printer.regex' => 'Invalid printer name. Only letters, numbers, spaces, hyphens, underscores, dots, and UNC paths (\\\\server\\printer) are allowed.',
            'legacy_cutoff_date.before_or_equal' => 'Legacy Cutoff Date must be a real date that is not in the future, or empty if this office never used the legacy OR system.',
        ]);

        $new = [
            'low_or_number_alert' => (string) (int) $input['low_or_number_alert'],
            'low_or_alert_frequency' => (string) (int) $input['low_or_alert_frequency'],
            'lx300_printer' => trim((string) ($input['lx300_printer'] ?? '')),
            'or_print_confirm' => $input['or_print_confirm'] ? '1' : '0',
            'legacy_cutoff_date' => (string) ($input['legacy_cutoff_date'] ?? ''),
        ];
        $before = OfficeSettings::all($office);

        $this->store(['agency_name' => $agency] + collect($new)->mapWithKeys(fn ($value, $key) => [OfficeSettings::key($key, $office) => $value])->all(), $by);

        // The old cutoff is recorded too: it decides what may be exported.
        $cutChanged = $new['legacy_cutoff_date'] !== trim($before['legacy_cutoff_date']);
        AuditEntry::record('record_edit', 'settings', null, $cutChanged ? ['legacy_cutoff_date' => $before['legacy_cutoff_date']] : null, ['agency_name' => $agency] + $new, $by, null, $office);

        $message = 'Settings saved successfully.';
        if ($cutChanged) {
            $message = $new['legacy_cutoff_date'] === ''
                ? 'Settings saved. The Legacy Cutoff Date is now not set: the Legacy System Export will not run until it is.'
                : 'Settings saved. Legacy Cutoff Date: '.date('F j, Y', strtotime($new['legacy_cutoff_date'])).'. The Legacy System Export accepts periods starting '.date('F j, Y', strtotime($new['legacy_cutoff_date'].' +1 day')).' or later.';
        }
        if ($new['or_print_confirm'] !== (trim($before['or_print_confirm']) === '0' ? '0' : '1')) {
            $message = $new['or_print_confirm'] === '1'
                ? 'Settings saved. OR Pre-Print Confirmation is now ON: every Print shows the receipt details first.'
                : 'Settings saved. OR Pre-Print Confirmation is now OFF: Print opens the receipt directly. The Printed Before warning and the print history still apply.';
        }

        return back()->with('status', $message);
    }

    /** @param array<string, string> $values by setting key */
    private function store(array $values, string $by): void
    {
        DB::transaction(fn () => DB::table('settings')->upsert(
            collect($values)->map(fn ($value, $key) => ['setting_key' => $key, 'setting_value' => $value, 'updated_by' => $by])->values()->all(),
            ['setting_key'], ['setting_value', 'updated_by'],
        ));
    }
}
