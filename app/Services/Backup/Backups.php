<?php

namespace App\Services\Backup;

use App\Models\AuditEntry;
use App\Support\BackupRetention;
use App\Support\BackupSchedule;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Automated and manual backups kept on this server. Scheduled events (reporting-period ends,
 * month ends, optionally a daily time) become jobs; a job writes a dump, checks the file and is
 * recorded with its checksum. A failed job is retried on a back-off; old backups are removed by
 * the retention rules once the administrator has switched that on. One backup runs at a time.
 *
 * shortcut: no Google Drive upload and no test-restore into a scratch database; a backup is
 * verified by its file (complete, every table present, row counts match). Add both when needed.
 */
final class Backups
{
    private const MAX_ATTEMPTS = 5;

    private const RETRY_MINUTES = [15, 60, 240, 1440];

    private const MISSED_GRACE_HOURS = 24;

    private const MAX_JOBS_PER_RUN = 6;

    /** @var resource|null */
    private $lock = null;

    /** @var array<string,string> */
    private array $settings = [];

    public function __construct()
    {
        $this->loadSettings();
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(config('app.timezone')));
    }

    // ── Settings ─────────────────────────────────────────────────────────────

    public function loadSettings(): void
    {
        $this->settings = DB::table('settings')->where('setting_key', 'like', 'backup\\_%')->pluck('setting_value', 'setting_key')->map(fn ($v) => (string) $v)->all();
    }

    public function setting(string $key, string $default = ''): string
    {
        return $this->settings[$key] ?? $default;
    }

    public function isOn(string $key): bool
    {
        return ($this->settings[$key] ?? '0') === '1';
    }

    public function save(string $key, string $value, string $by): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => $key], ['setting_value' => $value, 'updated_by' => $by]);
        $this->settings[$key] = $value;
    }

    public function dueTime(): string
    {
        $t = $this->setting('backup_due_time', '23:59');

        return BackupSchedule::isValidDueTime($t) ? $t : '23:59';
    }

    public function dailyTime(): string
    {
        $t = $this->setting('backup_daily_time', '17:30');

        return BackupSchedule::isValidDueTime($t) ? $t : '17:30';
    }

    /** @return array{enabled:bool,keep_min:int,scheduled_months:int,manual_days:int,daily_days:int} */
    public function retentionPolicy(): array
    {
        return [
            'enabled' => $this->isOn('backup_retention_enabled'),
            'keep_min' => max(BackupRetention::MIN_KEEP, (int) $this->setting('backup_retention_keep_min', '6')),
            'scheduled_months' => max(1, (int) $this->setting('backup_retention_scheduled_months', '60')),
            'manual_days' => max(1, (int) $this->setting('backup_retention_manual_days', '180')),
            'daily_days' => max(1, (int) $this->setting('backup_retention_daily_days', '30')),
        ];
    }

    // ── Where backups are kept ───────────────────────────────────────────────

    public function root(): string
    {
        $set = rtrim(str_replace('\\', '/', $this->setting('backup_storage_root')), '/');

        return $set !== '' ? $set : rtrim(str_replace('\\', '/', storage_path('app/backups')), '/');
    }

    /** Why a folder may not hold backups, or null when it may. A dump holds every record, so never where the web server serves files. */
    public static function refusal(string $path): ?string
    {
        $p = rtrim(str_replace('\\', '/', trim($path)), '/');
        if ($p === '' || preg_match('/[\x00-\x1f<>"|?*]/', $p) || str_starts_with($p, '//')) {
            return 'Enter a full folder path on this server.';
        }
        if (! preg_match('#^([A-Za-z]:)?/#', $p)) {
            return 'Enter a full folder path on this server, such as C:/urrs-backups.';
        }
        if (in_array('..', explode('/', $p), true)) {
            return 'The folder path cannot contain "..".';
        }
        $public = rtrim(str_replace('\\', '/', public_path()), '/');
        if (strcasecmp($p, $public) === 0 || str_starts_with(strtolower($p).'/', strtolower($public).'/')) {
            return 'Backup files in this folder can be downloaded directly from the web. Choose a folder outside the public folder.';
        }

        return null;
    }

    private function prepareRoot(): string
    {
        $root = $this->root();
        foreach ([$root, $root.'/.tmp'] as $dir) {
            if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new RuntimeException('The backup folder could not be created.');
            }
        }
        if (! is_writable($root)) {
            throw new RuntimeException('The backup folder cannot be written to.');
        }
        // Belt and braces: even a folder that ends up served by a web server refuses direct requests.
        @file_put_contents($root.'/.htaccess', "Require all denied\nDeny from all\n");

        return $root;
    }

    private function assertSpace(string $root): void
    {
        $need = (int) DB::selectOne('SELECT COALESCE(SUM(data_length + index_length), 0) AS b FROM information_schema.tables WHERE table_schema = DATABASE()')->b;
        $free = @disk_free_space($root);
        if ($free !== false && $free < max(104857600, 3 * $need)) {
            throw new RuntimeException('There is not enough free space in the backup folder.');
        }
    }

    /** @return string|null the full path of a finished backup's file, or null if it is not there */
    public function path(object|array $job): ?string
    {
        $job = (object) $job;
        $name = (string) ($job->filename ?? '');
        if (! BackupSchedule::isSafeFilename($name)) {
            return null;
        }
        foreach (array_unique([(string) ($job->storage_root ?? ''), $this->root()]) as $dir) {
            $p = rtrim(str_replace('\\', '/', $dir), '/').'/'.$name;
            if ($dir !== '' && is_file($p)) {
                return $p;
            }
        }

        return null;
    }

    // ── The lock ─────────────────────────────────────────────────────────────

    private function acquireLock(): bool
    {
        // The operating system drops this if the process dies, so a crash cannot lock backups out.
        $h = @fopen(storage_path('framework/backup.lock'), 'c');
        if ($h === false || ! flock($h, LOCK_EX | LOCK_NB)) {
            if ($h !== false) {
                fclose($h);
            }

            return false;
        }
        $this->lock = $h;

        return true;
    }

    private function releaseLock(): void
    {
        if ($this->lock !== null) {
            flock($this->lock, LOCK_UN);
            fclose($this->lock);
            $this->lock = null;
        }
    }

    // ── Entry points ─────────────────────────────────────────────────────────

    /** The scheduled pass: make the due events into jobs, run what is due, then retention. */
    public function runScheduled(DateTimeImmutable $now): array
    {
        $result = ['status' => 'ok', 'made' => 0, 'failed' => 0, 'created' => 0, 'recovered' => 0];
        if (! $this->acquireLock()) {
            return ['status' => 'busy'] + $result;
        }
        try {
            $stamp = $now->format('Y-m-d H:i:s');
            $this->recordGap($now);
            $this->save('backup_last_scheduler_run', $stamp, 'system');
            $result['recovered'] = $this->recoverInterrupted($stamp);
            if (! $this->isOn('backup_enabled')) {
                return ['status' => 'disabled'] + $result;
            }
            $result['created'] = $this->createDueEvents($now);
            $due = DB::table('backup_jobs')->where('trigger_type', '<>', 'manual')->where('attempts', '<', self::MAX_ATTEMPTS)
                ->where(fn ($q) => $q->where('generation_status', 'pending')->orWhere('generation_status', 'failed')
                    ->orWhere(fn ($w) => $w->where('generation_status', 'success')->where('verification_status', 'failed')))
                ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $stamp))
                ->orderBy('cutoff_date')->orderByRaw("FIELD(trigger_type, 'reporting_period', 'month_end', 'daily')")->limit(self::MAX_JOBS_PER_RUN)->get();
            foreach ($due as $job) {
                $this->runJob($job, $now) ? $result['made']++ : $result['failed']++;
            }
            $this->applyRetention($now);

            return $result;
        } finally {
            $this->releaseLock();
        }
    }

    /** A backup the administrator asks for now. Null if another backup is running. */
    public function runManual(string $by, DateTimeImmutable $now): ?object
    {
        if (! $this->acquireLock()) {
            return null;
        }
        try {
            $this->recoverInterrupted($now->format('Y-m-d H:i:s'));
            $id = DB::table('backup_jobs')->insertGetId(['job_uid' => bin2hex(random_bytes(16)), 'trigger_type' => BackupSchedule::MANUAL, 'cutoff_date' => $now->format('Y-m-d'), 'scheduled_at' => $now->format('Y-m-d H:i:s'), 'initiated_by' => $by]);
            $this->runJob(DB::table('backup_jobs')->find($id), $now);

            return DB::table('backup_jobs')->find($id);
        } finally {
            $this->releaseLock();
        }
    }

    /** One more attempt at a failed backup, beyond the automatic ones. Null if another backup is running. */
    public function retry(int $id, DateTimeImmutable $now): ?bool
    {
        if (! $this->acquireLock()) {
            return null;
        }
        try {
            $job = DB::table('backup_jobs')->find($id);

            return $job ? $this->runJob($job, $now) : false;
        } finally {
            $this->releaseLock();
        }
    }

    /** @return list<array{trigger:string,cutoff:string,scheduled_at:DateTimeImmutable}> */
    public function nextEvents(DateTimeImmutable $now, int $count): array
    {
        $events = BackupSchedule::upcoming($now, $this->dueTime(), $count);
        if ($this->isOn('backup_daily_enabled')) {
            $events[] = BackupSchedule::nextDaily($now, $this->dailyTime());
            usort($events, fn ($a, $b) => $a['scheduled_at'] <=> $b['scheduled_at']);
        }

        return array_slice($events, 0, $count);
    }

    /** Minutes between task runs, when that is too coarse for the chosen daily time. */
    public function slowSchedulerMinutes(): ?int
    {
        $gap = (int) $this->setting('backup_scheduler_gap', '0');

        return $this->isOn('backup_daily_enabled') && $gap > 15 ? $gap : null;
    }

    // ── Scheduling ───────────────────────────────────────────────────────────

    private function recordGap(DateTimeImmutable $now): void
    {
        $prev = $this->setting('backup_last_scheduler_run');
        if ($prev === '') {
            return;
        }
        $minutes = (int) round(($now->getTimestamp() - (new DateTimeImmutable($prev, $now->getTimezone()))->getTimestamp()) / 60);
        if ($minutes > 0 && $minutes <= 180) {
            $this->save('backup_scheduler_gap', (string) $minutes, 'system');
        }
    }

    private function createDueEvents(DateTimeImmutable $now): int
    {
        $start = $this->setting('backup_schedule_start', $now->format('Y-m-d'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $start)) {
            $start = $now->format('Y-m-d');
        }
        $created = 0;
        $missed = [];
        foreach (BackupSchedule::dueEvents($start, $now, $this->dueTime()) as $event) {
            $late = $event['scheduled_at'] < $now->modify('-'.self::MISSED_GRACE_HOURS.' hours');
            if ($this->ensureEvent($event, $late)) {
                $created++;
                if ($late) {
                    $missed[] = $event['cutoff'];
                }
            }
        }
        if ($this->isOn('backup_daily_enabled')) {
            $daily = BackupSchedule::latestDaily($this->setting('backup_daily_start'), $now, $this->dailyTime());
            if ($daily !== null && $this->ensureEvent($daily, false)) {
                $created++;
            }
        }
        if ($missed) {
            $this->notify('missed', 'warning', count($missed).' scheduled backup(s) did not run on time (cutoff '.implode(', ', array_unique($missed)).'). They are being made now and will hold the data as it stands now.', $now);
        }

        return $created;
    }

    private function ensureEvent(array $event, bool $late): bool
    {
        return DB::table('backup_jobs')->insertOrIgnore([
            'job_uid' => bin2hex(random_bytes(16)), 'trigger_type' => $event['trigger'], 'cutoff_date' => $event['cutoff'], 'event_key' => $event['event_key'],
            'scheduled_at' => $event['scheduled_at']->format('Y-m-d H:i:s'), 'was_late' => $late ? 1 : 0,
        ]) === 1;
    }

    /** A job left "running" by a crash goes back to being retried; its half-written file is removed. */
    private function recoverInterrupted(string $stamp): int
    {
        $n = DB::table('backup_jobs')->where('generation_status', 'running')->update(['generation_status' => 'failed', 'error_summary' => 'The backup was interrupted before it finished.', 'next_attempt_at' => $stamp]);
        $tmp = $this->root().'/.tmp';
        foreach (is_dir($tmp) ? (glob($tmp.'/*') ?: []) : [] as $f) {
            is_file($f) && @unlink($f);
        }

        return $n;
    }

    // ── One backup ───────────────────────────────────────────────────────────

    private function runJob(object $job, DateTimeImmutable $now): bool
    {
        $id = (int) $job->id;
        $attempt = (int) $job->attempts + 1;
        $stamp = $now->format('Y-m-d H:i:s');
        DB::table('backup_jobs')->where('id', $id)->update(['attempts' => $attempt, 'started_at' => $stamp, 'generation_status' => 'running', 'verification_status' => 'pending', 'verification_detail' => null, 'error_summary' => null, 'next_attempt_at' => null]);
        $attemptId = DB::table('backup_job_attempts')->insertGetId(['job_id' => $id, 'attempt_no' => $attempt, 'kind' => 'generate', 'started_at' => $stamp]);
        $temp = null;

        try {
            $root = $this->prepareRoot();
            $this->assertSpace($root);
            $gz = $this->isOn('backup_compress');
            $final = $this->freeName($root, $job, $gz, $now);
            $temp = $root.'/.tmp/'.$job->job_uid.($gz ? '.sql.gz' : '.sql');

            $counts = SqlDump::write($temp, $job->initiated_by ?: 'system');
            $note = SqlDump::check($temp, $counts);
            $sha = hash_file('sha256', $temp);
            $size = (int) filesize($temp);
            if (! @rename($temp, $root.'/'.$final)) {
                throw new RuntimeException('The finished backup could not be moved into the backup folder.');
            }
            $temp = null;
            @chmod($root.'/'.$final, 0600);
            if (hash_file('sha256', $root.'/'.$final) !== $sha) {
                throw new RuntimeException('The backup changed while being moved into place.');
            }

            DB::table('backup_jobs')->where('id', $id)->update([
                'finished_at' => $this->stamp(), 'filename' => $final, 'storage_root' => $root, 'file_size' => $size, 'sha256' => $sha, 'dump_method' => 'php',
                'generation_status' => 'success', 'verification_status' => 'file_checked', 'verification_detail' => mb_substr($note, 0, 480), 'drive_status' => 'not_configured',
            ]);
            DB::table('backup_job_attempts')->where('id', $attemptId)->update(['finished_at' => $this->stamp(), 'result' => 'success', 'message' => 'file_checked']);
            AuditEntry::record('backup', 'backup_jobs', (string) $job->job_uid, null, ['file' => $final, 'sha256' => $sha, 'bytes' => $size], $job->initiated_by ?: 'system', 'Created '.$final);

            if ((int) $job->was_late === 1 || $attempt > 1) {
                $this->notify('recovered', 'info', 'The backup for '.$job->cutoff_date.' was made after an earlier miss or failure.', $now, $id, (string) $id);
            } elseif ($this->isOn('backup_notify_success')) {
                $this->notify('success', 'info', 'The backup for '.$job->cutoff_date.' finished and was verified.', $now, $id, (string) $id);
            }

            return true;
        } catch (Throwable $e) {
            if ($temp !== null && is_file($temp)) {
                @unlink($temp);
            }
            $this->recordFailure($job, $attempt, $attemptId, $e, $now);

            return false;
        }
    }

    private function recordFailure(object $job, int $attempt, int $attemptId, Throwable $e, DateTimeImmutable $now): void
    {
        $id = (int) $job->id;
        $final = $attempt >= self::MAX_ATTEMPTS;
        $wait = self::RETRY_MINUTES[min($attempt, count(self::RETRY_MINUTES)) - 1];
        // The detail goes to the log; the screen and the alerts carry the plain message only.
        Log::error('Backup failed', ['job' => $job->job_uid, 'attempt' => $attempt, 'error' => $e->getMessage()]);
        $msg = mb_substr($e instanceof RuntimeException ? $e->getMessage() : 'The backup could not be made.', 0, 480);

        DB::table('backup_jobs')->where('id', $id)->update(['generation_status' => 'failed', 'verification_status' => 'not_run', 'error_summary' => $msg, 'next_attempt_at' => $final || $job->trigger_type === 'manual' ? null : $now->modify("+{$wait} minutes")->format('Y-m-d H:i:s')]);
        DB::table('backup_job_attempts')->where('id', $attemptId)->update(['finished_at' => $this->stamp(), 'result' => 'failed', 'message' => $msg]);
        $this->notify($final ? 'failed_final' : 'failed', $final ? 'danger' : 'warning',
            'The backup for '.$job->cutoff_date.' failed'.($final ? ' and will not be tried again automatically.' : '; it will be tried again in '.$wait.' minutes.').' '.$msg, $now, $id, (string) $id);
    }

    private function stamp(): string
    {
        return self::now()->format('Y-m-d H:i:s');
    }

    private function freeName(string $root, object $job, bool $gz, DateTimeImmutable $now): string
    {
        for ($copy = 1; $copy < 50; $copy++) {
            $name = BackupSchedule::filename($job->cutoff_date, $job->trigger_type, $gz, $now->format('His'), $copy);
            if (! is_file($root.'/'.$name)) {
                return $name;
            }
        }
        throw new RuntimeException('No free file name in the backup folder.');
    }

    // ── Retention ────────────────────────────────────────────────────────────

    /** Deletes only what BackupRetention chooses (backups confirmed good, beyond the newest few). Off until switched on. */
    public function applyRetention(DateTimeImmutable $now): int
    {
        $jobs = DB::table('backup_jobs')->whereNull('deleted_at')->get()->map(fn ($j) => (array) $j)->all();
        $n = 0;
        foreach (BackupRetention::select($jobs, $now, $this->retentionPolicy()) as $id => $reason) {
            $job = DB::table('backup_jobs')->find($id);
            $path = $job ? $this->path($job) : null;
            if ($path !== null && ! @unlink($path)) {
                continue;
            }
            DB::table('backup_jobs')->where('id', $id)->update(['deleted_at' => $now->format('Y-m-d H:i:s'), 'delete_reason' => $reason]);
            AuditEntry::record('backup', 'backup_jobs', (string) $job->job_uid, ['file' => $job->filename], null, 'system', 'Removed by retention: '.$reason);
            $n++;
        }

        return $n;
    }

    // ── Alerts ───────────────────────────────────────────────────────────────

    /** Always on the dashboard and the Automated Backups page; by email when an address is set. The same alert is not repeated within 6 hours. */
    public function notify(string $kind, string $level, string $message, DateTimeImmutable $now, ?int $jobId = null, string $scope = ''): void
    {
        try {
            $stamp = $now->format('Y-m-d H:i:s');
            $key = substr($kind.':'.$scope, 0, 80);
            $last = DB::table('backup_notifications')->where('throttle_key', $key)->orderByDesc('id')->first();
            if ($last && new DateTimeImmutable($last->created_at, $now->getTimezone()) > $now->modify('-6 hours')) {
                DB::table('backup_notifications')->where('id', $last->id)->update(['suppressed_count' => $last->suppressed_count + 1, 'last_seen_at' => $stamp]);

                return;
            }
            DB::table('backup_notifications')->insert(['kind' => $kind, 'level' => $level, 'throttle_key' => $key, 'message' => mb_substr($message, 0, 480), 'job_id' => $jobId, 'created_at' => $stamp, 'last_seen_at' => $stamp, 'email_status' => $this->email($kind, $message)]);
        } catch (Throwable $e) {
            Log::warning('Backup alert could not be recorded');
        }
    }

    private function email(string $kind, string $message): string
    {
        $to = $this->setting('backup_notify_email');
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return 'none';
        }
        try {
            Mail::raw($message."\n\nOpen URRS, then Backup & Restore, Automated Backups, for details.\n", fn ($m) => $m->to($to)->subject('URRS backup: '.str_replace('_', ' ', $kind)));

            return 'sent';
        } catch (Throwable $e) {
            return 'failed';
        }
    }

    /** @return list<object> */
    public static function openNotifications(int $limit = 50): array
    {
        return DB::table('backup_notifications')->whereNull('acknowledged_at')->orderByRaw("FIELD(level, 'danger', 'warning', 'info')")->orderByDesc('id')->limit($limit)->get()->all();
    }

    /** For the administrator's dashboard. */
    public static function dashboardAlerts(): array
    {
        $b = new self;
        $out = [];
        if ($b->isOn('backup_enabled')) {
            $last = $b->setting('backup_last_scheduler_run');
            if ($last === '' || new DateTimeImmutable($last, new DateTimeZone(config('app.timezone'))) < self::now()->modify('-26 hours')) {
                $out[] = ['level' => 'warning', 'title' => 'Automatic backups are not running', 'message' => $last === '' ? 'The scheduled task has never run on this server.' : 'The scheduled task last ran on '.$last.'.'];
            }
        }
        $urgent = array_values(array_filter(self::openNotifications(), fn ($n) => $n->level !== 'info'));
        if ($urgent) {
            $out[] = ['level' => $urgent[0]->level, 'title' => count($urgent) === 1 ? 'A backup needs attention' : count($urgent).' backup alerts need attention', 'message' => $urgent[0]->message];
        }

        return $out;
    }
}
