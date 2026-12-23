<?php

namespace App\Services\Backup;

use App\Exceptions\RestoreRefused;
use App\Models\AuditEntry;
use App\Models\User;
use App\Services\LostReceipts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Restoring the whole database, every office's. One administrator asks with the file and a reason, another
 * approves; only then does anything change. The request and its file are kept outside the database, which
 * the restore replaces, and the file is deleted once the request is decided or a day old.
 */
final class Restores
{
    private const HOURS = 24;

    /** @return array{id:string,name:string,file:string,sha256:string,size:int,include_users:bool,reason:string,made_at:?string,requested_by:string,requested_name:string,requested_id:int,requested_at:string}|null */
    public static function pending(): ?array
    {
        $r = json_decode((string) @file_get_contents(self::record()), true);
        if (! is_array($r)) {
            return null;
        }
        if (now()->subHours(self::HOURS)->gt($r['requested_at']) || ! is_file(self::path($r))) {
            self::discard();

            return null;
        }

        return $r;
    }

    private static function record(): string
    {
        return RestoreGate::dir().'/pending.json';
    }

    private static function path(array $request): string
    {
        return RestoreGate::dir().'/'.$request['file'];
    }

    public static function discard(): void
    {
        File::delete(File::glob(RestoreGate::dir().'/pending*'));
    }

    public static function ask(UploadedFile $upload, bool $includeUsers, string $reason, User $by): void
    {
        if ($p = self::pending()) {
            throw new RestoreRefused("A restore asked for by {$p['requested_by']} is already waiting. Withdraw it first. Nothing was changed.");
        }
        $name = $upload->getClientOriginalName();
        $file = RestoreFile::read($upload->getRealPath(), $name, $includeUsers);

        $id = Str::random(32);
        $stored = "pending-{$id}.sql".(str_ends_with(strtolower($name), '.gz') ? '.gz' : '');
        $upload->move(RestoreGate::dir(), $stored);
        $path = RestoreGate::dir().'/'.$stored;
        File::put(self::record(), json_encode([
            'id' => $id, 'name' => $name, 'file' => $stored, 'sha256' => hash_file('sha256', $path), 'size' => filesize($path), 'include_users' => $includeUsers, 'reason' => $reason,
            'made_at' => $file->madeAt(), 'requested_by' => $by->username, 'requested_name' => $by->name, 'requested_id' => $by->id, 'requested_at' => now()->toDateTimeString(),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        self::audit('restore_request', $name, ['reason' => $reason, 'include_users' => $includeUsers], $by->username);
    }

    public static function withdraw(string $id, User $by): void
    {
        $p = self::expected($id);
        self::discard();
        self::audit('restore_withdraw', $p['name'], ['requested_by' => $p['requested_by'], 'reason' => $p['reason']], $by->username);
    }

    /**
     * What the waiting restore would undo, as things stand now.
     *
     * @return array{missing: list<array<string,mixed>>, changed: list<array<string,mixed>>, deleted: list<array<string,mixed>>, counts: list<array{label:string,now:int,then:int}>}|null
     */
    public static function impact(): ?array
    {
        if (! $p = self::pending()) {
            return null;
        }
        $file = RestoreFile::read(self::path($p), $p['name'], $p['include_users']);

        return $file->receipts() + ['counts' => $file->counts()];
    }

    /** The waiting request, if it is still the one the person saw. */
    private static function expected(string $id): array
    {
        $p = self::pending();

        return $p !== null && $p['id'] === $id ? $p : throw new RestoreRefused('That restore is no longer waiting: it was approved, withdrawn, or is more than a day old. Nothing was changed.');
    }

    /** Approves and restores. Returns what to tell the person; throws RestoreRefused when nothing changed or it failed. */
    public static function approve(string $id, User $by): string
    {
        self::mayApprove(self::expected($id), $by);
        set_time_limit(0);
        ignore_user_abort(true);   // closing the browser must not stop it halfway

        return RestoreGate::exclusively(function () use ($id, $by) {
            $p = self::expected($id);   // again: another approval may have been waiting for the same lock
            self::mayApprove($p, $by);

            return self::restore($p, $by->username);
        });
    }

    private static function mayApprove(array $p, User $by): void
    {
        if ($p['requested_id'] === $by->id || $p['requested_by'] === $by->username) {
            throw new RestoreRefused('You asked for this restore, so another administrator must approve it. Nothing was changed.');
        }
    }

    private static function restore(array $p, string $by): string
    {
        $path = self::path($p);
        if (hash_file('sha256', $path) !== $p['sha256']) {
            throw new RestoreRefused('The file waiting on the server changed after it was checked, so it was not used. Withdraw this restore and ask again. Nothing was changed.');
        }
        $file = RestoreFile::read($path, $p['name'], $p['include_users']);
        $unfinished = RestoreGate::unfinished();

        // Counted again now that nobody can add to it. After a restore that was cut off there may be no tables to compare or back up.
        $lost = $before = [];
        try {
            $lost = $file->receipts();
            $before = LostReceipts::ready() ? LostReceipts::open()->get('l.*')->map(fn ($r) => (array) $r)->all() : [];
        } catch (Throwable $e) {
            $unfinished ? report($e) : throw $e;
        }
        try {
            $safety = (new Backups)->runManual($by, Backups::now());
        } catch (Throwable $e) {
            $unfinished ? report($e) : throw $e;
            $safety = null;
        }
        if (! $unfinished && $safety?->generation_status !== 'success') {
            throw new RestoreRefused('A backup of the current database is made before every restore, and it could not be made, so nothing was restored. '
                .($safety === null ? 'Another backup is running. Wait for it to finish and try again.' : $safety->error_summary));
        }
        $safety = $safety?->generation_status === 'success' ? $safety : null;

        $detail = ['requested_by' => $p['requested_by'], 'approved_by' => $by, 'reason' => $p['reason'], 'sha256' => $p['sha256'], 'safety_backup' => $safety?->filename];
        $done = 0;
        RestoreGate::startReplacing();
        try {
            $file->run($done);
        } catch (Throwable $e) {
            Log::error('Restore failed after '.$done.' statements: '.$e->getMessage());

            throw new RestoreRefused(self::putBack($p, $safety, $detail + ['statements_executed' => $done], $by, $done));
        }

        if ($safety) {
            // A backup is written while its own job is still running, so that is how the restored job list has it.
            // It has just been restored in full: without this it would be listed later as interrupted.
            rescue(fn () => DB::table('backup_jobs')->where('generation_status', 'running')->update([
                'generation_status' => 'success', 'verification_status' => 'restore_verified', 'verification_detail' => 'Restored in full.', 'finished_at' => now(),
                'filename' => mb_substr($p['name'], 0, 120), 'storage_root' => $safety->storage_root, 'file_size' => $p['size'], 'sha256' => $p['sha256'],
            ]));
        }
        $n = array_map('count', $lost) + ['missing' => 0, 'changed' => 0, 'deleted' => 0];
        $note = self::keepList($lost, $before, $p['name']);
        self::recordOutcome($safety, $p['name'], $detail + ['statements_executed' => $done, 'user_rows_skipped' => $file->skipped, 'included_users' => $p['include_users'] ? 'yes' : 'no', 'receipts_missing' => $n['missing'], 'receipts_changed' => $n['changed'], 'receipts_deleted' => $n['deleted']], $by, 'Restored from '.$p['name']);
        RestoreGate::clear();
        self::discard();

        return "Database restored from {$p['name']}. {$done} statements executed."
            .($safety ? " The database as it was before is kept as {$safety->filename}." : '')
            .($file->skipped > 0 ? " {$file->skipped} user-account statement(s) were skipped because Include user accounts was not selected." : '')
            .($n['missing'] > 0 ? " {$n['missing']} ".Str::plural('receipt', $n['missing']).' made after the backup must be entered again; '.($n['missing'] === 1 ? 'its OR number is' : 'their OR numbers are').' held until then.' : '')
            .($n['changed'] + $n['deleted'] > 0 ? ' '.($n['changed'] + $n['deleted']).' changed or deleted since the backup must be checked.' : '')
            .$note
            .(self::behind() ? ' This backup is from an older version of URRS: the ICT administrator must run "php artisan migrate" on the server before anyone continues.' : '');
    }

    /** After a restore that failed: the database as it was, from the backup just made. Returns what to tell the person. */
    private static function putBack(array $p, ?object $safety, array $detail, string $by, int $done): string
    {
        $failed = "Restore failed after {$done} statements.";
        try {
            $safety || throw new RestoreRefused('No backup was made before this restore.');
            $n = 0;
            RestoreFile::read($safety->storage_root.'/'.$safety->filename, $safety->filename, $p['include_users'])->run($n);
            // The backup has its own job as still running.
            DB::table('backup_jobs')->where('job_uid', $safety->job_uid)->update(array_diff_key((array) $safety, ['id' => 0]));
            RestoreGate::clear();
        } catch (Throwable $e) {
            report($e);
            self::recordOutcome($safety, $p['name'], $detail, $by, 'FAILED restore from '.$p['name']);

            return $failed.' The database may be partly restored, so URRS stays closed to everyone but administrators, who can open Backup & Restore only. '
                .($safety ? "The database as it was before is in {$safety->filename}, in the backup folder {$safety->storage_root}: restore that file." : 'Restore the backup made before the first attempt.');
        }
        self::recordOutcome($safety, $p['name'], $detail + ['put_back' => true], $by, 'FAILED restore from '.$p['name']);
        self::discard();

        return $failed." The database was put back as it was, from {$safety->filename}, so nothing changed. The cause is in the system log.";
    }

    /** Says where the list went if the database could not take it: without it the offices would not know what to enter again. */
    private static function keepList(array $lost, array $before, string $name): string
    {
        if (array_filter($lost) === [] && $before === []) {
            return '';
        }
        try {
            LostReceipts::keep($lost, $name, $before);

            return '';
        } catch (Throwable $e) {
            report($e);
            $path = RestoreGate::dir().'/lost-receipts-'.now()->format('Ymd_His').'.json';
            File::put($path, json_encode(['lost' => $lost, 'before' => $before], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return " The list of those receipts could not be saved in URRS and their OR numbers are NOT held: it is on the server in {$path}.";
        }
    }

    /**
     * Written after the restore, so it survives it. The restored tables do not know the safety
     * backup, so its record is put back too, and it stays listed and downloadable. Neither may hide
     * the outcome of the restore: after a failed one these tables may not even be there.
     */
    private static function recordOutcome(?object $safety, string $name, array $detail, string $by, string $notes): void
    {
        try {
            if ($safety && ! DB::table('backup_jobs')->where('job_uid', $safety->job_uid)->exists()) {
                DB::table('backup_jobs')->insert(array_diff_key((array) $safety, ['id' => 0]));
            }
        } catch (Throwable $e) {
            report($e);
        }
        self::audit('restore', $name, $detail, $by, $notes);
    }

    private static function audit(string $event, string $name, array $detail, string $by, ?string $notes = null): void
    {
        // After a restore that was cut off the audit log may not be there.
        rescue(fn () => AuditEntry::record($event, 'database', mb_substr($name, 0, 100), null, $detail, $by, $notes === null ? null : mb_substr($notes, 0, 255)));
    }

    /** Whether the database now lacks changes this version of URRS makes to it. */
    private static function behind(): bool
    {
        try {
            $made = array_map(fn ($file) => basename($file, '.php'), glob(database_path('migrations/*.php')) ?: []);

            return array_diff($made, DB::table('migrations')->pluck('migration')->all()) !== [];
        } catch (Throwable) {
            return true;
        }
    }
}
