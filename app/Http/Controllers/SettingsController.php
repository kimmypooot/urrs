<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** System settings: the few values the installation reads (agency name, alert thresholds, printer, print confirmation, legacy cutoff). */
class SettingsController extends Controller
{
    private const DEFAULTS = [
        'agency_name' => '',
        'low_or_number_alert' => '10',
        'low_or_alert_frequency' => '1',
        'lx300_printer' => 'LX-300',
        'or_print_confirm' => '1',
        'legacy_cutoff_date' => '',
    ];

    public function index(): Response
    {
        $stored = DB::table('settings')->whereIn('setting_key', array_keys(self::DEFAULTS))->pluck('setting_value', 'setting_key')->all();
        $v = $stored + self::DEFAULTS;

        return Inertia::render('Settings', ['values' => [
            'agency_name' => (string) $v['agency_name'],
            'low_or_number_alert' => (int) $v['low_or_number_alert'],
            'low_or_alert_frequency' => ctype_digit(trim($v['low_or_alert_frequency'])) && (int) $v['low_or_alert_frequency'] >= 1 ? (int) $v['low_or_alert_frequency'] : 1,
            'lx300_printer' => (string) $v['lx300_printer'],
            'or_print_confirm' => trim($v['or_print_confirm']) !== '0',
            'legacy_cutoff_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($v['legacy_cutoff_date'])) ? trim($v['legacy_cutoff_date']) : '',
        ]]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'agency_name' => ['nullable', 'string', 'max:255'],
            'low_or_number_alert' => ['required', 'integer', 'between:1,999'],
            'low_or_alert_frequency' => ['required', 'integer', 'between:1,999'],
            // Letters, numbers, spaces and a UNC path only: the name reaches a print command.
            'lx300_printer' => ['required', 'string', 'max:260', 'regex:/^[A-Za-z0-9 _.\\\\\/\-]+$/'],
            'or_print_confirm' => ['required', 'boolean'],
            'legacy_cutoff_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'low_or_number_alert.between' => 'Low OR Number Alert Threshold must be a whole number from 1 to 999.',
            'low_or_alert_frequency.between' => 'Low OR Number Alert Frequency must be a whole number from 1 to 999.',
            'lx300_printer.regex' => 'Invalid printer name. Only letters, numbers, spaces, hyphens, underscores, dots, and UNC paths (\\\\server\\printer) are allowed.',
            'legacy_cutoff_date.before_or_equal' => 'Legacy Cutoff Date must be a real date that is not in the future, or empty if this office never used the legacy OR system.',
        ]);

        $new = [
            'agency_name' => trim((string) ($input['agency_name'] ?? '')),
            'low_or_number_alert' => (string) (int) $input['low_or_number_alert'],
            'low_or_alert_frequency' => (string) (int) $input['low_or_alert_frequency'],
            'lx300_printer' => trim($input['lx300_printer']),
            'or_print_confirm' => $input['or_print_confirm'] ? '1' : '0',
            'legacy_cutoff_date' => (string) ($input['legacy_cutoff_date'] ?? ''),
        ];
        $before = (DB::table('settings')->whereIn('setting_key', array_keys($new))->pluck('setting_value', 'setting_key')->all()) + self::DEFAULTS;

        DB::transaction(fn () => DB::table('settings')->upsert(
            collect($new)->map(fn ($value, $key) => ['setting_key' => $key, 'setting_value' => $value, 'updated_by' => $request->user()->username])->values()->all(),
            ['setting_key'], ['setting_value', 'updated_by'],
        ));

        // The old cutoff is recorded too: it decides what may be exported.
        $cutChanged = $new['legacy_cutoff_date'] !== trim($before['legacy_cutoff_date']);
        AuditEntry::record('record_edit', 'settings', null, $cutChanged ? ['legacy_cutoff_date' => $before['legacy_cutoff_date']] : null, $new, $request->user()->username);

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
}
