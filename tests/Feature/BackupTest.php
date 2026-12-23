<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Backup\Backups;
use App\Services\Backup\RestoreGate;
use App\Services\Backup\Restores;
use App\Services\Backup\SqlDump;
use App\Support\BackupRetention;
use App\Support\BackupSchedule;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/urrs-bk-'.bin2hex(random_bytes(4));
        $this->actingAs(User::factory()->administrator()->create());
        $this->setting('backup_storage_root', $this->dir);
        DB::table('funds')->insert(['fund_no' => '01', 'fund_desc' => "O'BRIEN \\ FUND; DROP TABLE users", 'fund_acct' => 'A']);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/{,.}*', GLOB_BRACE) ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            } elseif (is_dir($f) && ! in_array(basename($f), ['.', '..'], true)) {
                array_map('unlink', array_filter(glob($f.'/{,.}*', GLOB_BRACE) ?: [], 'is_file'));
                @rmdir($f);
            }
        }
        @rmdir($this->dir);
        File::deleteDirectory(RestoreGate::dir());
        parent::tearDown();
    }

    /** Asked for by one administrator and approved by another; what the last of them was answered. */
    private function restore(string $sql, string $name = 'b.sql', bool $users = false): TestResponse
    {
        $me = auth()->user();
        $res = $this->post('/backup/restore', ['sql_file' => $this->upload($sql, $name), 'confirm_text' => 'RESTORE', 'reason' => 'Test', 'include_users' => $users]);
        if ($pending = Restores::pending()) {
            $res = $this->actingAs(User::factory()->administrator()->create())->post('/backup/restore/approve', ['id' => $pending['id'], 'confirm_text' => 'RESTORE']);
            $this->actingAs($me);
        }

        return $res;
    }

    /** A failed restore is put back by making the tables again, which ends the test's transaction: the next test starts fresh. */
    private function replacesTables(): void
    {
        RefreshDatabaseState::$migrated = false;
    }

    private function setting(string $k, string $v): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => $k], ['setting_value' => $v]);
    }

    private function upload(string $sql, string $name = 'b.sql'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $sql);
    }

    public function test_only_administrators_reach_backup(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/backup', '/backup/download', '/backup/seed', '/backup/automated'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/backup/restore', [])->assertForbidden();
    }

    public function test_pages_render_and_the_download_is_a_complete_backup(): void
    {
        $this->get('/backup')->assertOk();
        $this->get('/backup/automated')->assertOk();

        $res = $this->get('/backup/download')->assertOk();
        $sql = $res->streamedContent();
        $this->assertStringContainsString('CREATE TABLE `funds`', $sql);
        $this->assertStringContainsString(SqlDump::END_MARK, $sql);
        $this->assertStringNotContainsString('CREATE TABLE `sessions`', $sql);

        $this->get('/backup/seed')->assertOk();
    }

    public function test_a_dump_reads_back_exactly_even_with_quotes_backslashes_and_semicolons_in_the_data(): void
    {
        $path = $this->dir.'/t.sql';
        mkdir($this->dir, 0775, true);
        $counts = SqlDump::write($path, 'tester');

        $this->assertSame(1, $counts['funds']);
        $this->assertStringContainsString('tables', SqlDump::check($path, $counts));

        $inserts = array_values(array_filter(SqlDump::statements(file_get_contents($path)), fn ($s) => str_starts_with($s, 'INSERT INTO `funds`')));
        $this->assertCount(1, $inserts);
        $this->assertStringContainsString("O\\'BRIEN \\\\ FUND; DROP TABLE users", $inserts[0]);
    }

    public function test_a_truncated_or_foreign_file_fails_the_check(): void
    {
        mkdir($this->dir, 0775, true);
        $path = $this->dir.'/t.sql';
        $counts = SqlDump::write($path, 'tester');

        file_put_contents($this->dir.'/cut.sql', substr(file_get_contents($path), 0, 400));
        file_put_contents($this->dir.'/other.sql', "SELECT 1;\n");

        foreach (['cut.sql', 'other.sql'] as $f) {
            try {
                SqlDump::check($this->dir.'/'.$f, $counts);
                $this->fail("{$f} passed");
            } catch (\RuntimeException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_the_restore_accepts_only_what_the_dump_writes(): void
    {
        $t = SqlDump::tables();
        $kind = fn (string $s) => SqlDump::classify($s, $t)['kind'];

        $this->assertSame('insert', $kind("INSERT INTO `funds` (`fund_no`) VALUES\n('9')"));
        $this->assertSame('drop', $kind('DROP TABLE IF EXISTS `funds`'));
        $this->assertSame('create', $kind('CREATE TABLE `funds` (`a` int)'));
        $this->assertSame('set', $kind('SET FOREIGN_KEY_CHECKS = 0'));
        foreach ([
            'DROP DATABASE urrs', 'DROP TABLE `mysql`', 'UPDATE users SET role = 1', 'DELETE FROM funds', 'GRANT ALL ON *.* TO x',
            'CREATE TRIGGER x BEFORE INSERT ON funds FOR EACH ROW SET @a=1', 'SET GLOBAL sql_mode = 1', 'INSERT INTO `mysql`.`user` VALUES (1)',
            'INSERT INTO `funds` SELECT * FROM `users`', 'LOAD DATA INFILE 1', 'CREATE USER x',
        ] as $bad) {
            $this->assertSame('reject', $kind($bad), $bad);
        }
    }

    public function test_a_restore_needs_the_typed_word_and_a_clean_file_and_changes_nothing_otherwise(): void
    {
        $before = DB::table('funds')->count();
        $good = "-- x\nINSERT INTO `funds` (`fund_no`, `fund_desc`, `fund_acct`) VALUES ('77', 'RESTORED', 'A');\n".str_repeat('-- pad', 30)."\n";

        $this->post('/backup/restore', ['sql_file' => $this->upload($good), 'reason' => 'Test', 'confirm_text' => 'nope'])->assertSessionHasErrors('confirm_text');
        $this->post('/backup/restore', ['sql_file' => $this->upload($good, 'b.txt'), 'reason' => 'Test', 'confirm_text' => 'RESTORE'])->assertSessionHasErrors('sql_file');
        $hostile = $good."UPDATE `users` SET role = 'administrator';\n";
        $this->restore($hostile)->assertSessionHas('error', fn ($m) => str_contains($m, 'nothing was changed'));

        $this->assertSame($before, DB::table('funds')->count());

        $this->restore($good)->assertSessionHas('status', fn ($m) => str_contains($m, '1 statements executed'));
        $this->assertDatabaseHas('funds', ['fund_no' => '77']);
        $this->assertDatabaseHas('audit_log', ['event_type' => 'restore']);
    }

    private function restoreFunds(string ...$funds)
    {
        $sql = implode('', array_map(fn ($no) => "INSERT INTO `funds` (`fund_no`, `fund_desc`, `fund_acct`) VALUES ('{$no}', 'RESTORED', 'A');\n", $funds));

        return $this->restore($sql.str_repeat('-- pad', 30)."\n");
    }

    public function test_a_restore_first_makes_a_backup_of_what_it_replaces(): void
    {
        $res = $this->restoreFunds('77');

        $job = DB::table('backup_jobs')->sole();
        $this->assertSame(['manual', 'success'], [$job->trigger_type, $job->generation_status]);
        $res->assertSessionHas('status', fn ($m) => str_contains($m, $job->filename));
        $dump = (string) file_get_contents($this->dir.'/'.$job->filename);
        $this->assertStringNotContainsString("'RESTORED'", $dump);   // taken before, not after
        $this->assertStringContainsString("O\\'BRIEN", $dump);
        $this->assertSame($job->filename, json_decode(DB::table('audit_log')->where('event_type', 'restore')->value('new_value'), true)['safety_backup']);
    }

    public function test_nothing_is_restored_when_the_safety_backup_cannot_be_made(): void
    {
        $this->setting('backup_storage_root', str_replace('\\', '/', __FILE__));

        $this->restoreFunds('77')->assertSessionHas('error', fn ($m) => str_contains($m, 'nothing was restored'));
        $this->assertDatabaseMissing('funds', ['fund_no' => '77']);
    }

    public function test_the_backup_restored_from_is_not_left_listed_as_running(): void
    {
        // As the restored job list has it: the file was written before its own job was finished.
        DB::table('backup_jobs')->insert(['job_uid' => str_repeat('a', 32), 'trigger_type' => 'month_end', 'cutoff_date' => '2026-11-30', 'generation_status' => 'pending']);
        $sql = "INSERT INTO `backup_jobs` (`job_uid`, `trigger_type`, `cutoff_date`, `generation_status`) VALUES ('".str_repeat('b', 32)."', 'month_end', '2026-11-30', 'running');\n".str_repeat('-- pad', 30)."\n";
        $name = 'Full-SQL-Backup-as-of-Nov-30-2026-Month-End.sql';

        $this->restore($sql, $name)->assertSessionHas('status');

        $this->assertDatabaseHas('backup_jobs', ['job_uid' => str_repeat('b', 32), 'generation_status' => 'success', 'verification_status' => 'restore_verified', 'filename' => $name, 'sha256' => hash('sha256', $sql)]);
        $this->assertDatabaseHas('backup_jobs', ['job_uid' => str_repeat('a', 32), 'generation_status' => 'pending']);
    }

    public function test_the_page_keeps_showing_the_last_restore_and_the_way_back(): void
    {
        $this->replacesTables();
        $last = fn () => $this->get('/backup')->assertOk()->viewData('page')['props']['lastRestore'];
        $this->assertNull($last());

        $this->restoreFunds('77');
        $this->get('/dashboard');   // the passing message is gone by now

        $this->assertSame([false, 'b.sql', DB::table('backup_jobs')->value('filename')], [$last()['failed'], $last()['file'], $last()['safety_backup']]);

        $this->restoreFunds('77');   // already there, so it stops
        $this->assertTrue($last()['failed']);
    }

    public function test_a_refused_file_makes_no_backup(): void
    {
        $this->restore("UPDATE `users` SET role = 'administrator';\n".str_repeat('-- pad', 30)."\n")->assertSessionHas('error');
        $this->assertDatabaseCount('backup_jobs', 0);
    }

    public function test_a_restore_that_fails_names_the_safety_backup_and_is_on_record(): void
    {
        $this->replacesTables();
        $res = $this->restoreFunds('77', '77');   // the second is a duplicate

        $file = DB::table('backup_jobs')->value('filename');
        $res->assertSessionHas('error', fn ($m) => str_contains($m, 'after 1 statements') && str_contains($m, $file));
        $this->assertDatabaseHas('audit_log', ['event_type' => 'restore', 'notes' => 'FAILED restore from b.sql']);
    }

    public function test_a_backup_from_an_older_version_says_the_database_must_be_updated(): void
    {
        $this->restoreFunds('77')->assertSessionHas('status', fn ($m) => ! str_contains($m, 'php artisan migrate'));

        DB::table('migrations')->orderByDesc('id')->limit(1)->delete();
        $this->restoreFunds('78')->assertSessionHas('status', fn ($m) => str_contains($m, 'php artisan migrate'));
    }

    public function test_user_accounts_are_restored_only_when_asked(): void
    {
        $sql = "INSERT INTO `users` (`imis_user_id`, `username`, `name`, `role`) VALUES (999001, 'ghost', 'G', 'collecting-officer');\n".str_repeat('-- pad', 30)."\n";

        $this->restore($sql)->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['username' => 'ghost']);

        $this->restore($sql, users: true)->assertSessionHas('status');
        $this->assertDatabaseHas('users', ['username' => 'ghost']);
    }

    public function test_a_manual_backup_is_made_checked_recorded_and_downloadable(): void
    {
        $res = $this->post('/backup/automated/run')->assertSessionHas('status');
        $job = DB::table('backup_jobs')->first();

        $this->assertSame(['success', 'file_checked'], [$job->generation_status, $job->verification_status]);
        $this->assertTrue(BackupSchedule::isSafeFilename($job->filename));
        $this->assertSame(hash_file('sha256', $this->dir.'/'.$job->filename), $job->sha256);
        $this->assertFileExists($this->dir.'/.htaccess');

        $this->get("/backup/automated/{$job->id}/download")->assertOk()->assertDownload($job->filename);
        $this->assertDatabaseHas('audit_log', ['event_type' => 'backup', 'record_key' => $job->job_uid]);
    }

    public function test_the_scheduled_pass_does_nothing_while_off_and_makes_due_events_once_when_on(): void
    {
        $b = new Backups;
        $now = new DateTimeImmutable('2026-07-21 08:00', new \DateTimeZone('Asia/Manila'));

        $this->assertSame('disabled', $b->runScheduled($now)['status']);
        $this->assertSame(0, DB::table('backup_jobs')->count());

        $this->setting('backup_enabled', '1');
        $this->setting('backup_schedule_start', '2026-07-01');
        $b = new Backups;
        $r = $b->runScheduled($now);
        $this->assertSame(0, $r['failed']);
        $this->assertSame(1, DB::table('backup_jobs')->where('generation_status', 'success')->count()); // the Jul 20 period end; Jun 30 is before the start

        $again = (new Backups)->runScheduled($now);
        $this->assertSame([0, 0], [$again['created'], $again['made']]);
    }

    public function test_a_failure_is_recorded_retried_later_and_raises_an_alert(): void
    {
        $this->setting('backup_storage_root', str_replace('\\', '/', __FILE__)); // a file, so no folder can be made there
        $job = (new Backups)->runManual('admin', new DateTimeImmutable('now'));

        $this->assertSame('failed', $job->generation_status);
        $this->assertNotNull($job->error_summary);
        $this->assertGreaterThan(0, DB::table('backup_notifications')->count());
        $this->assertNotEmpty(Backups::dashboardAlerts());
    }

    public function test_retention_never_touches_what_is_not_confirmed_good_or_the_newest(): void
    {
        $now = new DateTimeImmutable('2026-12-18');
        $job = fn (int $id, string $cut, string $v = 'file_checked', string $trigger = 'month_end') => ['id' => $id, 'trigger_type' => $trigger, 'cutoff_date' => $cut, 'generation_status' => 'success', 'verification_status' => $v, 'finished_at' => $cut.' 23:00:00', 'deleted_at' => null, 'filename' => "f$id.sql"];
        $jobs = [$job(1, '2015-01-31'), $job(2, '2015-02-28', 'failed'), $job(3, '2026-11-30'), $job(4, '2026-10-31'), $job(5, '2026-09-30')];
        $policy = ['enabled' => true, 'keep_min' => 3, 'scheduled_months' => 60, 'manual_days' => 180, 'daily_days' => 30];

        $this->assertSame([1], array_keys(BackupRetention::select($jobs, $now, $policy)));
        $this->assertSame([], BackupRetention::select($jobs, $now, ['enabled' => false] + $policy));
        $this->assertSame([], BackupRetention::select(array_slice($jobs, 0, 3), $now, $policy), 'the newest three are always kept');
    }

    public function test_settings_are_validated_and_automatic_deletion_needs_confirmation(): void
    {
        $base = ['enabled' => true, 'due_time' => '23:59', 'daily_time' => '17:30', 'retention_scheduled_months' => 60, 'retention_manual_days' => 180, 'retention_daily_days' => 30, 'retention_keep_min' => 6];

        $this->put('/backup/automated', ['due_time' => '25:00'] + $base)->assertSessionHasErrors('due_time');
        $this->put('/backup/automated', ['storage_root' => public_path('x')] + $base)->assertSessionHasErrors('storage_root');
        $this->put('/backup/automated', ['storage_root' => 'relative/dir'] + $base)->assertSessionHasErrors('storage_root');
        $this->put('/backup/automated', ['retention_enabled' => true] + $base)->assertSessionHasErrors('retention_confirm');
        $this->assertSame('0', DB::table('settings')->where('setting_key', 'backup_retention_enabled')->value('setting_value') ?? '0');

        $this->put('/backup/automated', ['retention_enabled' => true, 'retention_confirm' => 'enable'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('1', DB::table('settings')->where('setting_key', 'backup_retention_enabled')->value('setting_value'));
        $this->assertSame(date('Y-m-d'), DB::table('settings')->where('setting_key', 'backup_schedule_start')->value('setting_value'));
        $this->assertDatabaseHas('audit_log', ['record_key' => 'backup_settings']);
    }
}
