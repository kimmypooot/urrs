<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Exceptions\RestoreRefused;
use App\Models\AuditEntry;
use App\Models\Office;
use App\Models\User;
use App\Services\Backup\RestoreGate;
use App\Services\Backup\Restores;
use App\Services\Backup\SqlDump;
use App\Support\OfficeScope;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Backup & Restore: a backup to download now, the seed lists, and the restore waiting for approval (RestoreController). */
class BackupController extends Controller
{
    /** Receipts of each kind listed before a restore is approved. All of them are kept. */
    private const SHOWN = 200;

    public function index(Request $request): Response
    {
        $stats = [];
        foreach (SqlDump::tables() as $t) {
            $stats[] = ['table' => $t, 'rows' => DB::table($t)->count()];
        }

        $pending = Restores::pending();
        $me = $request->user();

        return Inertia::render('Backup/Index', [
            'stats' => $stats,
            // After a restore that was cut off the audit log may not be there, and this page must open.
            'lastRestore' => rescue($this->lastRestore(...)),
            'unfinished' => RestoreGate::unfinished(),
            'pending' => $pending === null ? null : Arr::only($pending, ['id', 'name', 'size', 'include_users', 'reason', 'made_at', 'requested_by', 'requested_name', 'requested_at']) + ['own' => $pending['requested_id'] === $me->id],
            // Reading the whole file takes a moment, so the page opens first.
            'impact' => $pending === null ? null : Inertia::defer(fn () => $this->impact()),
            'otherAdministrators' => User::where('role', UserRole::Administrator)->whereKeyNot($me->id)->exists(),
        ]);
    }

    /**
     * What the waiting restore would undo: the first of each kind, and how many there are.
     *
     * @return array<string, mixed>
     */
    private function impact(): array
    {
        try {
            $i = Restores::impact();
        } catch (RestoreRefused $e) {
            return ['error' => $e->getMessage()];
        } catch (Throwable $e) {
            report($e);

            return ['error' => 'What would be lost cannot be shown'.(RestoreGate::unfinished() ? ': the last restore did not finish, so there is nothing whole to compare with.' : '. The cause is in the system log.')];
        }
        if ($i === null) {
            return ['error' => 'That restore is no longer waiting.'];
        }
        $offices = OfficeScope::labels() ?? Office::pluck('office_name', 'id')->all();
        $kinds = collect(['missing', 'changed', 'deleted'])->mapWithKeys(fn ($k) => [$k => [
            'count' => count($i[$k]),
            'rows' => array_map(fn ($r) => Arr::only($r, ['or_no', 'or_date', 'payor', 'total']) + ['office' => $offices[$r['office_id'] ?? 0] ?? null], array_slice($i[$k], 0, self::SHOWN)),
        ]]);

        return $kinds->all() + ['counts' => $i['counts']];
    }

    /**
     * How the last restore ended and the backup made before it: the message shown at the end is easy to miss.
     *
     * @return array{failed: bool, put_back: bool, file: string, by: string, at: string, safety_backup: ?string}|null
     */
    private function lastRestore(): ?array
    {
        $entry = DB::table('audit_log')->where('event_type', 'restore')->orderByDesc('id')->first();

        $detail = json_decode((string) $entry?->new_value, true) ?? [];

        return $entry === null ? null : [
            'failed' => str_starts_with((string) $entry->notes, 'FAILED'), 'file' => (string) $entry->record_key, 'by' => $entry->username, 'at' => $entry->created_at,
            'safety_backup' => $detail['safety_backup'] ?? null, 'put_back' => $detail['put_back'] ?? false, 'requested_by' => $detail['requested_by'] ?? null, 'reason' => $detail['reason'] ?? null,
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
}
