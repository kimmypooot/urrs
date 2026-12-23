<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Services\Backup\Backups;
use App\Services\Backup\SqlDump;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Backup & Restore: a backup to download now, the seed lists, and restoring from a file. */
class BackupController extends Controller
{
    public function index(): Response
    {
        $stats = [];
        foreach (SqlDump::tables() as $t) {
            $stats[] = ['table' => $t, 'rows' => DB::table($t)->count()];
        }

        return Inertia::render('Backup/Index', ['stats' => $stats, 'lastRestore' => $this->lastRestore()]);
    }

    /**
     * How the last restore ended and the backup made before it: the message shown at the end is easy to miss.
     *
     * @return array{failed: bool, file: string, by: string, at: string, safety_backup: ?string}|null
     */
    private function lastRestore(): ?array
    {
        $entry = DB::table('audit_log')->where('event_type', 'restore')->orderByDesc('id')->first();

        return $entry === null ? null : [
            'failed' => str_starts_with((string) $entry->notes, 'FAILED'), 'file' => (string) $entry->record_key, 'by' => $entry->username, 'at' => $entry->created_at,
            'safety_backup' => json_decode((string) $entry->new_value, true)['safety_backup'] ?? null,
        ];
    }

    public function download(Request $request): StreamedResponse
    {
        $name = 'urrs_backup_'.date('Ymd_His').'.sql';
        $by = $request->user()->username;
        AuditEntry::record('backup', 'database', $name, null, null, $by, 'Downloaded '.$name);

        return response()->streamDownload(function () use ($by) {
            $tmp = tempnam(sys_get_temp_dir(), 'urrs');
            try {
                SqlDump::write($tmp, $by);
                readfile($tmp);
            } finally {
                @unlink($tmp);
            }
        }, $name, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store']);
    }

    /** The lists a fresh installation needs: classifications, account codes and preset fees. */
    public function seed(): StreamedResponse
    {
        $pdo = DB::connection()->getPdo();
        $lists = [
            'collection_categories' => ['Collection categories', 'id'],
            'collection_subcategories' => ['Collection subcategories', 'id'],
            'account_codes' => ['Account codes', 'fund_no, code'],
            'preset_fees' => ['Preset fees', 'fund_no, code'],
        ];

        return response()->streamDownload(function () use ($pdo, $lists) {
            echo "-- URRS seed export: collection classifications, account codes and preset fees.\n-- Import on a fresh installation of the same URRS version or a later one.\n\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSTART TRANSACTION;\n\n";
            $delete = $insert = '';
            foreach ($lists as $table => [$title, $order]) {
                $rows = DB::table($table)->orderByRaw($order)->get()->map(fn ($r) => (array) $r)->all();
                $delete = "DELETE FROM {$table};\n".$delete;
                if (! $rows) {
                    continue;
                }
                $cols = implode(', ', array_map(fn ($c) => "`{$c}`", array_keys($rows[0])));
                $values = array_map(fn ($r) => '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $r)).')', $rows);
                $insert .= "-- {$title}\nINSERT INTO {$table} ({$cols}) VALUES\n".implode(",\n", $values).";\n\n";
            }
            echo $delete."\n".$insert."COMMIT;\nSET FOREIGN_KEY_CHECKS = 1;\n";
        }, 'urrs_seed_'.date('Ymd_His').'.sql', ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * Restore. The whole file is validated first and nothing runs unless every statement passes: MySQL
     * commits DDL at once, so a transaction around the restore would protect little, and refusing to
     * start is the only reliable safeguard. User accounts are replaced only when the operator opts in.
     */
    public function restore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'confirm_text' => ['required', 'string'],
            'sql_file' => ['required', 'file', 'max:262144'],
            'include_users' => ['boolean'],
        ], ['sql_file.required' => 'Choose the backup file to restore.']);

        if (strtoupper(trim($data['confirm_text'])) !== 'RESTORE') {
            return back()->withErrors(['confirm_text' => 'Restore cancelled. You must type RESTORE to confirm.']);
        }
        $file = $request->file('sql_file');
        $name = $file->getClientOriginalName();
        if (! preg_match('/\.sql(\.gz)?$/i', $name)) {
            return back()->withErrors(['sql_file' => 'Only .sql or .sql.gz backup files are accepted.']);
        }
        $raw = (string) file_get_contents($file->getRealPath());
        $sql = str_ends_with(strtolower($name), '.gz') ? @gzdecode($raw) : $raw;
        if ($sql === false || strlen($sql) < 100) {
            return back()->withErrors(['sql_file' => 'The backup file is empty or unreadable.']);
        }

        $tables = SqlDump::tables();
        $includeUsers = (bool) ($data['include_users'] ?? false);
        $plan = [];
        $errors = [];
        $skipped = 0;
        foreach (SqlDump::statements($sql) as $i => $stmt) {
            $c = SqlDump::classify($stmt, $tables);
            if ($c['kind'] === 'reject') {
                if (count($errors) < 8) {
                    $errors[] = 'statement '.($i + 1).' — '.$c['reason'];
                }

                continue;
            }
            if ($c['table'] === 'users' && ! $includeUsers) {
                $skipped++;

                continue;
            }
            $plan[] = $stmt;
        }
        if ($errors) {
            Log::warning('Restore refused for '.$name.' — '.implode(' | ', $errors));

            return back()->with('error', 'Restore aborted and nothing was changed. This file contains statements the system will not execute: '.implode('; ', $errors).'.');
        }
        if (! $plan) {
            return back()->with('error', 'Nothing to restore: the file contained no applicable statements.');
        }

        // What is about to be replaced, users included: the way back if this was the wrong file or it stops halfway.
        set_time_limit(0);
        $by = $request->user()->username;
        $safety = (new Backups)->runManual($by, Backups::now());
        if ($safety === null || $safety->generation_status !== 'success') {
            return back()->with('error', 'A backup of the current database is made before every restore, and it could not be made, so nothing was restored. '
                .($safety === null ? 'Another backup is running. Wait for it to finish and try again.' : $safety->error_summary));
        }

        $pdo = DB::connection()->getPdo();
        $done = 0;
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($plan as $stmt) {
                $pdo->exec($stmt);
                $done++;
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (Throwable $e) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            Log::error('Restore failed after '.$done.' statements: '.$e->getMessage());

            $this->recordRestore($safety, $name, ['statements_executed' => $done, 'safety_backup' => $safety->filename], $by, 'FAILED restore from '.$name);

            return back()->with('error', "Restore failed after {$done} statements. The database may be partly restored, because MySQL cannot roll back CREATE or DROP. The database as it was before is in {$safety->filename}, in the backup folder {$safety->storage_root}: restore that file before continuing.");
        }

        // A backup is written while its own job is still running, so that is how the restored job list has it.
        // It has just been restored in full: without this it would be listed later as interrupted.
        rescue(fn () => DB::table('backup_jobs')->where('generation_status', 'running')->update([
            'generation_status' => 'success', 'verification_status' => 'restore_verified', 'verification_detail' => 'Restored in full.', 'finished_at' => now(),
            'filename' => mb_substr($name, 0, 120), 'storage_root' => $safety->storage_root, 'file_size' => $file->getSize(), 'sha256' => hash('sha256', $raw),
        ]));
        $this->recordRestore($safety, $name, ['statements_executed' => $done, 'user_rows_skipped' => $skipped, 'included_users' => $includeUsers ? 'yes' : 'no', 'safety_backup' => $safety->filename], $by, 'Restored from '.$name);
        $msg = "Database restored from {$name}. {$done} statements executed. The database as it was before is kept as {$safety->filename}.";
        if ($skipped > 0) {
            $msg .= " {$skipped} user-account statement(s) were skipped because Include user accounts was not selected.";
        }

        if ($this->behind()) {
            $msg .= ' This backup is from an older version of URRS: the ICT administrator must run "php artisan migrate" on the server before anyone continues.';
        }

        return back()->with('status', $msg);
    }

    /**
     * Written after the restore, so it survives it. The restored tables do not know the safety
     * backup, so its record is put back too, and it stays listed and downloadable. Neither may hide
     * the outcome of the restore: after a failed one these tables may not even be there.
     */
    private function recordRestore(object $safety, string $name, array $detail, string $by, string $notes): void
    {
        try {
            if (! DB::table('backup_jobs')->where('job_uid', $safety->job_uid)->exists()) {
                DB::table('backup_jobs')->insert(array_diff_key((array) $safety, ['id' => 0]));
            }
            AuditEntry::record('restore', 'database', mb_substr($name, 0, 100), null, $detail, $by, mb_substr($notes, 0, 255));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Whether the database now lacks changes this version of URRS makes to it. */
    private function behind(): bool
    {
        try {
            $made = array_map(fn ($file) => basename($file, '.php'), glob(database_path('migrations/*.php')) ?: []);

            return array_diff($made, DB::table('migrations')->pluck('migration')->all()) !== [];
        } catch (Throwable) {
            return true;
        }
    }
}
