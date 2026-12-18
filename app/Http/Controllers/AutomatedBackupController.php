<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Services\Backup\Backups;
use App\Support\BackupRetention;
use App\Support\BackupSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Automated Backups: the schedule, the history of backups kept on this server, and what needs attention. */
class AutomatedBackupController extends Controller
{
    public function index(): Response
    {
        $b = new Backups;
        $now = Backups::now();
        $label = fn (object $j) => BackupSchedule::triggerLabel($j->trigger_type);

        return Inertia::render('Backup/Automated', [
            'settings' => [
                'enabled' => $b->isOn('backup_enabled'),
                'due_time' => $b->dueTime(),
                'daily_enabled' => $b->isOn('backup_daily_enabled'),
                'daily_time' => $b->dailyTime(),
                'compress' => $b->isOn('backup_compress'),
                'notify_email' => $b->setting('backup_notify_email'),
                'notify_success' => $b->isOn('backup_notify_success'),
                'storage_root' => $b->setting('backup_storage_root'),
                'retention_enabled' => $b->isOn('backup_retention_enabled'),
                'retention_scheduled_months' => (int) $b->setting('backup_retention_scheduled_months', '60'),
                'retention_manual_days' => (int) $b->setting('backup_retention_manual_days', '180'),
                'retention_daily_days' => (int) $b->setting('backup_retention_daily_days', '30'),
                'retention_keep_min' => (int) $b->setting('backup_retention_keep_min', '6'),
            ],
            'activeRoot' => $b->root(),
            'lastRun' => $b->setting('backup_last_scheduler_run') ?: null,
            'slowMinutes' => $b->slowSchedulerMinutes(),
            'upcoming' => array_map(fn ($e) => ['label' => BackupSchedule::triggerLabel($e['trigger']), 'cutoff' => $e['cutoff'], 'at' => $e['scheduled_at']->format('Y-m-d H:i')], $b->nextEvents($now, 6)),
            'jobs' => DB::table('backup_jobs')->whereNull('deleted_at')->whereNotNull('started_at')->orWhere(fn ($q) => $q->whereNull('deleted_at')->where('trigger_type', '<>', 'manual'))
                ->orderByDesc('cutoff_date')->orderByDesc('id')->limit(100)->get()
                ->map(fn ($j) => [
                    'id' => $j->id, 'kind' => $label($j), 'cutoff' => $j->cutoff_date, 'finished_at' => $j->finished_at, 'file' => $j->filename, 'size' => $j->file_size,
                    'status' => $j->generation_status, 'verification' => $j->verification_status, 'detail' => $j->verification_detail, 'error' => $j->error_summary,
                    'attempts' => $j->attempts, 'next_attempt_at' => $j->next_attempt_at, 'late' => (bool) $j->was_late, 'by' => $j->initiated_by,
                    'downloadable' => $j->filename !== null && $b->path($j) !== null,
                ]),
            'alerts' => array_map(fn ($n) => ['id' => $n->id, 'level' => $n->level, 'message' => $n->message, 'at' => $n->created_at, 'repeats' => $n->suppressed_count], Backups::openNotifications()),
            'minKeep' => BackupRetention::MIN_KEEP,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $b = new Backups;
        $d = $request->validate([
            'enabled' => ['boolean'], 'compress' => ['boolean'], 'notify_success' => ['boolean'], 'daily_enabled' => ['boolean'], 'retention_enabled' => ['boolean'],
            'due_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'daily_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'notify_email' => ['nullable', 'email', 'max:120'],
            'storage_root' => ['nullable', 'string', 'max:200'],
            'retention_scheduled_months' => ['required', 'integer', 'between:1,600'],
            'retention_manual_days' => ['required', 'integer', 'between:1,3650'],
            'retention_daily_days' => ['required', 'integer', 'between:1,3650'],
            'retention_keep_min' => ['required', 'integer', 'between:'.BackupRetention::MIN_KEEP.',1000'],
            'retention_confirm' => ['nullable', 'string'],
        ], [
            'due_time.regex' => 'Enter the backup time as HH:MM, for example 23:59.',
            'daily_time.regex' => 'Enter the daily backup time as HH:MM, for example 17:30.',
            'notify_email.email' => 'The alert email address is not valid.',
        ]);

        $root = trim((string) ($d['storage_root'] ?? ''));
        if ($root !== '' && ($why = Backups::refusal($root)) !== null) {
            return back()->withErrors(['storage_root' => $why]);
        }
        $retentionOn = (bool) ($d['retention_enabled'] ?? false);
        // Automatic deletion stays off until someone deliberately confirms it.
        if ($retentionOn && ! $b->isOn('backup_retention_enabled') && strtoupper(trim((string) ($d['retention_confirm'] ?? ''))) !== 'ENABLE') {
            return back()->withErrors(['retention_confirm' => 'Automatic deletion was not switched on. Type ENABLE to confirm it.']);
        }

        $flag = fn (string $k) => (bool) ($d[$k] ?? false) ? '1' : '0';
        $now = Backups::now();
        $values = [
            'backup_enabled' => $flag('enabled'), 'backup_compress' => $flag('compress'), 'backup_notify_success' => $flag('notify_success'),
            'backup_due_time' => $d['due_time'], 'backup_daily_enabled' => $flag('daily_enabled'), 'backup_daily_time' => $d['daily_time'],
            'backup_notify_email' => (string) ($d['notify_email'] ?? ''), 'backup_storage_root' => $root,
            'backup_retention_enabled' => $flag('retention_enabled'), 'backup_retention_scheduled_months' => (string) $d['retention_scheduled_months'],
            'backup_retention_manual_days' => (string) $d['retention_manual_days'], 'backup_retention_daily_days' => (string) $d['retention_daily_days'],
            'backup_retention_keep_min' => (string) $d['retention_keep_min'],
        ];
        // Events that pass while backups are off are deliberately not made later.
        if ($values['backup_enabled'] === '1' && ! $b->isOn('backup_enabled')) {
            $values['backup_schedule_start'] = $now->format('Y-m-d');
        }
        // A time already passed today is not made at once: daily backups start from the next one.
        if ($values['backup_daily_enabled'] === '1' && (! $b->isOn('backup_daily_enabled') || $d['daily_time'] !== $b->dailyTime())) {
            $values['backup_daily_start'] = $now->format('Y-m-d H:i:s');
        }

        $old = $new = [];
        foreach ($values as $k => $v) {
            if ($b->setting($k) !== $v) {
                $old[$k] = $b->setting($k);
                $new[$k] = $v;
                $b->save($k, $v, $request->user()->username);
            }
        }
        if ($new) {
            AuditEntry::record('backup', 'settings', 'backup_settings', $old, $new, $request->user()->username, 'Backup settings changed');
        }

        return back()->with('status', $new ? 'Backup settings saved.' : 'No changes to save.');
    }

    /** Makes one backup now; the request stays open until it has been made and checked. */
    public function run(Request $request): RedirectResponse
    {
        set_time_limit(0);
        $job = (new Backups)->runManual($request->user()->username, Backups::now());

        return match (true) {
            $job === null => back()->with('error', 'Another backup is running. Wait for it to finish and try again.'),
            $job->generation_status === 'success' => back()->with('status', 'Backup made and checked: '.$job->filename),
            default => back()->with('error', 'The backup could not be made. '.$job->error_summary),
        };
    }

    public function retry(int $job): RedirectResponse
    {
        set_time_limit(0);
        abort_unless(DB::table('backup_jobs')->where('id', $job)->whereNull('deleted_at')->exists(), 404);

        return match ((new Backups)->retry($job, Backups::now())) {
            null => back()->with('error', 'Another backup is running. Wait for it to finish and try again.'),
            true => back()->with('status', 'The backup was made.'),
            false => back()->with('error', 'The backup failed again. See the history for the reason.'),
        };
    }

    public function acknowledge(Request $request, int $alert): RedirectResponse
    {
        DB::table('backup_notifications')->where('id', $alert)->whereNull('acknowledged_at')->update(['acknowledged_at' => Backups::now()->format('Y-m-d H:i:s'), 'acknowledged_by' => $request->user()->username]);

        return back();
    }

    public function download(Request $request, int $job): BinaryFileResponse
    {
        $row = DB::table('backup_jobs')->where('id', $job)->whereNull('deleted_at')->first();
        $path = $row ? (new Backups)->path($row) : null;
        abort_if($path === null, 404);
        AuditEntry::record('backup', 'backup_jobs', (string) $row->job_uid, null, null, $request->user()->username, 'Downloaded '.$row->filename);

        return response()->download($path, $row->filename, ['Cache-Control' => 'no-store']);
    }
}
