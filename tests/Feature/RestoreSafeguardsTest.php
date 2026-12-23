<?php

namespace Tests\Feature;

use App\Models\OrHeader;
use App\Models\User;
use App\Services\Backup\RestoreGate;
use App\Services\Backup\Restores;
use App\Services\Backup\SqlDump;
use App\Services\LostReceipts;
use App\Services\OrInventory;
use App\Services\OrNumbers;
use App\Support\OrNumberRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Restoring the whole database: two administrators, nobody else working meanwhile, and no receipt lost without a trace. */
class RestoreSafeguardsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private User $ana;

    private User $ben;

    private int $office;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = str_replace('\\', '/', sys_get_temp_dir()).'/urrs-rs-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        RestoreGate::$wait = 0;
        $this->office = self::homeOffice();
        [$this->ana, $this->ben] = User::factory()->administrator()->count(2)->create()->all();
        DB::table('settings')->updateOrInsert(['setting_key' => 'backup_storage_root'], ['setting_value' => $this->dir]);
        DB::table('funds')->insert(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
    }

    protected function tearDown(): void
    {
        RestoreGate::leave();
        File::deleteDirectory(RestoreGate::dir());
        File::deleteDirectory($this->dir);
        RestoreGate::$wait = 20;
        parent::tearDown();
    }

    private function receipt(string $no, array $over = []): OrHeader
    {
        return OrHeader::forceCreate($over + ['or_no' => $no, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => "PAYOR {$no}", 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 100, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T', 'office_id' => $this->office]);
    }

    /** A complete backup of the database as it is now. */
    private function dump(): string
    {
        SqlDump::write($path = $this->dir.'/dump.sql', 'tester');

        return (string) file_get_contents($path);
    }

    private function small(string $fund = '77'): string
    {
        return "INSERT INTO `funds` (`fund_no`, `fund_desc`, `fund_acct`) VALUES ('{$fund}', 'RESTORED', 'A');\n".str_repeat('-- pad', 30)."\n";
    }

    private function ask(string $sql, ?User $by = null, array $over = [])
    {
        return $this->actingAs($by ?? $this->ana)->post('/backup/restore', $over + ['sql_file' => UploadedFile::fake()->createWithContent('b.sql', $sql), 'confirm_text' => 'RESTORE', 'reason' => 'Server failure']);
    }

    private function approve(?User $by = null, array $over = [])
    {
        return $this->actingAs($by ?? $this->ben)->post('/backup/restore/approve', $over + ['id' => Restores::pending()['id'] ?? 'none', 'confirm_text' => 'RESTORE']);
    }

    /** The tables are really dropped and made again here, which ends the test's transaction: the next test starts from a fresh database. */
    private function replacesTables(): void
    {
        RefreshDatabaseState::$migrated = false;
    }

    public function test_asking_changes_nothing_until_another_administrator_approves(): void
    {
        $this->ask($this->small(), over: ['reason' => ''])->assertSessionHasErrors('reason');
        $this->ask($this->small())->assertSessionHas('status', fn ($m) => str_contains($m, 'another administrator'));
        $this->assertDatabaseMissing('funds', ['fund_no' => '77']);
        $this->assertDatabaseCount('backup_jobs', 0);

        $this->approve($this->ana)->assertSessionHas('error', fn ($m) => str_contains($m, 'another administrator'));
        $this->approve(over: ['confirm_text' => 'yes'])->assertSessionHasErrors('confirm_text');
        $this->approve(over: ['id' => 'old'])->assertSessionHas('error');
        $this->approve(User::factory()->create())->assertForbidden();
        $this->assertDatabaseMissing('funds', ['fund_no' => '77']);

        $this->approve()->assertSessionHas('status');
        $this->assertDatabaseHas('funds', ['fund_no' => '77']);
        $entry = DB::table('audit_log')->where('event_type', 'restore')->sole();
        $detail = json_decode($entry->new_value, true);
        $this->assertSame([$this->ana->username, $this->ben->username, 'Server failure'], [$detail['requested_by'], $detail['approved_by'], $detail['reason']]);
        $this->assertNull(Restores::pending());
    }

    public function test_a_request_can_be_withdrawn_expires_and_is_one_at_a_time(): void
    {
        $this->ask($this->small());
        $this->ask($this->small('78'), $this->ben)->assertSessionHas('error', fn ($m) => str_contains($m, 'already waiting'));

        $this->actingAs($this->ben)->delete('/backup/restore', ['id' => Restores::pending()['id']])->assertSessionHas('status');
        $this->assertNull(Restores::pending());
        $this->assertSame([], glob(RestoreGate::dir().'/pending*'), 'The uploaded database is not kept.');

        $this->ask($this->small());
        $record = RestoreGate::dir().'/pending.json';
        file_put_contents($record, json_encode(['requested_at' => now()->subHours(25)->toDateTimeString()] + json_decode(file_get_contents($record), true)));
        $this->assertNull(Restores::pending());
        $this->approve()->assertSessionHas('error');
        $this->assertDatabaseMissing('funds', ['fund_no' => '77']);
    }

    public function test_a_file_changed_after_it_was_checked_is_not_restored(): void
    {
        $this->ask($this->small());
        file_put_contents(glob(RestoreGate::dir().'/pending*.sql')[0], $this->small('66'));

        $this->approve()->assertSessionHas('error', fn ($m) => str_contains($m, 'changed'));
        $this->assertDatabaseMissing('funds', ['fund_no' => '66']);
    }

    public function test_the_page_shows_what_would_be_lost_before_anyone_approves(): void
    {
        $this->receipt('0001');
        $edited = $this->receipt('0002');
        $gone = $this->receipt('0003');
        $sql = $this->dump();
        $this->receipt('0004');
        $edited->forceFill(['payor' => 'NEW PAYOR'])->save();
        $gone->delete();
        $this->ask($sql);

        $props = $this->actingAs($this->ben)->get('/backup')->viewData('page')['props'];
        $this->assertSame([$this->ana->username, 'b.sql', false], [$props['pending']['requested_by'], $props['pending']['name'], $props['pending']['own']]);

        $lost = Restores::impact();
        $this->assertSame([['0004'], ['0002'], ['0003']], array_map(fn ($k) => array_column($lost[$k], 'or_no'), ['missing', 'changed', 'deleted']));
        $this->assertSame('NEW PAYOR', $lost['changed'][0]['payor']);
        $this->assertDatabaseHas('or_headers', ['or_no' => '0004']);
    }

    public function test_a_full_restore_puts_the_backup_back_and_keeps_the_newer_receipts_on_a_list(): void
    {
        $this->replacesTables();
        DB::table('or_number_ranges')->insert(['range_start' => '0001', 'range_end' => '0010', 'current_no' => '0002', 'is_active' => 1, 'created_by' => 'T', 'office_id' => $this->office]);
        $this->receipt('0001');
        $sql = $this->dump();
        $this->receipt('0002', ['total' => 250]);
        $this->ask($sql);
        $this->receipt('0003');   // issued while the request was waiting

        $this->approve()->assertSessionMissing('error');
        $this->assertStringContainsString('2 receipts', session('status'));

        $this->assertSame(['0001'], DB::table('or_headers')->pluck('or_no')->all());
        $this->assertSame(['0002', '0003'], DB::table('restore_receipts')->orderBy('or_no')->pluck('or_no')->all());
        $this->assertNull(RestoreGate::enter());

        // The numbers are on paper already: nothing else may get them.
        $officer = User::factory()->create(['office_id' => $this->office]);
        $this->actingAs($officer);
        $this->assertSame('0004', OrNumbers::peek()['or_no']);
        $this->assertSame(7, OrInventory::snapshot()['remaining']);
        $page = $this->get('/or/restored')->assertOk()->viewData('page')['props'];
        $this->assertSame(['0002', '0003'], array_column($page['receipts'], 'or_no'));
        $this->assertContains('2 receipts to enter again', array_column($this->get('/dashboard')->viewData('page')['props']['notices'], 'title'));

        // Entered again, it leaves the list by itself.
        $this->receipt('0002', ['total' => 250]);
        $this->assertSame(['0003'], array_column($this->get('/or/restored')->viewData('page')['props']['receipts'], 'or_no'));
    }

    public function test_a_restore_that_fails_puts_the_database_back_as_it_was(): void
    {
        $this->replacesTables();
        $this->receipt('0001');
        $sql = str_replace(SqlDump::END_MARK, "INSERT INTO `funds` (`fund_no`) VALUES ('01');", $this->dump());   // stops at the very end
        $this->receipt('0002');
        $this->ask($sql);

        $this->approve()->assertSessionHas('error', fn ($m) => str_contains($m, 'put back as it was'));

        $this->assertSame(['0001', '0002'], DB::table('or_headers')->orderBy('or_no')->pluck('or_no')->all());
        $this->assertDatabaseHas('audit_log', ['event_type' => 'restore', 'notes' => 'FAILED restore from b.sql']);
        $this->assertSame('success', DB::table('backup_jobs')->sole()->generation_status);
        $this->assertDatabaseCount('restore_receipts', 0);
        $this->assertNull(RestoreGate::enter());
    }

    public function test_everyone_is_kept_out_while_a_restore_runs_and_let_in_after(): void
    {
        $this->actingAs($this->ana);
        $other = fopen(RestoreGate::lockFile(), 'c');
        flock($other, LOCK_EX);

        $this->get('/dashboard')->assertStatus(503)->assertSee('being restored');
        $this->postJson('/or', [])->assertStatus(503)->assertJsonStructure(['message']);
        $this->artisan('backup:run')->expectsOutputToContain('restore')->assertSuccessful();

        flock($other, LOCK_UN);
        fclose($other);
        $this->get('/dashboard')->assertOk();
    }

    public function test_a_restore_does_not_start_while_someone_is_still_saving(): void
    {
        $this->ask($this->small());
        $saving = fopen(RestoreGate::lockFile(), 'c');
        flock($saving, LOCK_SH);

        $this->approve()->assertSessionHas('error', fn ($m) => str_contains($m, 'still working'));
        $this->assertDatabaseMissing('funds', ['fund_no' => '77']);
        $this->assertNotNull(Restores::pending(), 'It can be approved again.');

        flock($saving, LOCK_UN);
        fclose($saving);
        $this->get('/dashboard')->assertOk();
        $this->approve()->assertSessionHas('status');
    }

    public function test_after_a_restore_that_was_cut_off_only_the_backup_pages_open(): void
    {
        RestoreGate::mark(RestoreGate::REPLACING);

        $this->actingAs(User::factory()->create())->get('/dashboard')->assertStatus(503)->assertSee('did not finish');
        $this->actingAs($this->ana)->get('/dashboard')->assertStatus(503);
        $this->get('/backup')->assertOk();

        $this->ask($this->small());
        $this->approve()->assertSessionHas('status');
        $this->get('/dashboard')->assertOk();

        RestoreGate::mark(RestoreGate::REPLACING);
        $this->artisan('restore:unblock', ['--force' => true])->assertSuccessful();
        $this->get('/dashboard')->assertOk();
    }

    public function test_a_failure_right_after_a_table_is_dropped_is_put_back_too(): void
    {
        $this->replacesTables();
        $this->receipt('0001');
        $this->ask(str_replace('CREATE TABLE `raaf_reports` (', "CREATE TABLE `raaf_reports` (\n  `x` no_such_type,", $this->dump()));

        $this->approve()->assertSessionHas('error', fn ($m) => str_contains($m, 'put back as it was'));

        $this->assertDatabaseCount('raaf_reports', 0);
        $this->assertDatabaseHas('or_headers', ['or_no' => '0001']);
        $this->assertNull(RestoreGate::enter());
    }

    public function test_a_cut_off_restore_can_be_repaired_from_the_page_even_with_tables_gone(): void
    {
        $this->replacesTables();
        $this->receipt('0001');
        $sql = $this->dump();
        $this->ask($this->small());
        $this->approve()->assertSessionHas('status');   // leaves the list of tables behind, as any restore does
        RestoreGate::mark(RestoreGate::REPLACING);
        DB::unprepared('SET FOREIGN_KEY_CHECKS = 0; DROP TABLE or_headers; DROP TABLE audit_log; DROP TABLE backup_jobs; DROP TABLE restore_receipts; SET FOREIGN_KEY_CHECKS = 1');

        $this->actingAs($this->ana)->get('/backup')->assertOk();
        $this->ask($sql)->assertSessionHas('status');
        $this->actingAs($this->ben)->get('/backup')->assertOk();
        $this->approve()->assertSessionHas('status');

        $this->assertDatabaseHas('or_headers', ['or_no' => '0001']);
        $this->assertNull(RestoreGate::enter());
    }

    private function lost(string $no, string $kind = LostReceipts::MISSING, float $total = 100): int
    {
        return DB::table('restore_receipts')->insertGetId(['office_id' => $this->office, 'kind' => $kind, 'or_no' => $no, 'or_date' => '2026-07-01', 'payor' => 'P', 'total' => $total, 'restored_from' => 'b.sql', 'restored_at' => now()]);
    }

    public function test_a_held_number_is_given_only_to_its_own_receipt(): void
    {
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => '100', 'nature' => 'FEE']);
        DB::table('or_number_ranges')->insert(['range_start' => '0001', 'range_end' => '0010', 'current_no' => '0001', 'is_active' => 1, 'created_by' => 'T', 'office_id' => $this->office]);
        DB::table('recycled_or_numbers')->insert(['or_no' => '0002', 'office_id' => $this->office, 'recycled_at' => now(), 'recycled_by' => 'T']);
        $this->lost('0001', total: 250);
        $this->lost('0002');
        $officer = User::factory()->create(['office_id' => $this->office]);
        $this->actingAs($officer);
        $this->assertSame('0003', OrNumbers::peek()['or_no']);
        $this->assertSame('0003', OrNumberRange::nextFree('0001', '0010'));

        $form = fn (string $no, int $amount) => ['or_no' => $no, 'or_no_manual' => true, 'or_date' => '2026-07-01', 'fund_no' => '01', 'payor' => 'P', 'col_off' => 'X', 'trans_type' => 1, 'items' => [['code' => '100', 'nature' => 'FEE', 'descript' => '', 'amount' => $amount]]];
        $this->post('/or', $form('0001', 90))->assertSessionHas('error', fn ($m) => str_contains($m, 'is held'));
        $this->assertDatabaseCount('or_headers', 0);

        $this->post('/or', $form('0001', 250))->assertSessionMissing('error')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('or_headers', ['or_no' => '0001', 'total' => 250]);

        // Another receipt cannot be renumbered to one either.
        $or = OrHeader::where('or_no', '0001')->first();
        $this->put("/or/{$or->id}", $form('0002', 250) + ['or_date_modified' => null])->assertSessionHas('error', fn ($m) => str_contains($m, 'is held'));

        // Deleted after it was entered again: its number is free, as for any receipt.
        $this->delete("/or/{$or->id}", ['reason' => 'Wrong'])->assertSessionHas('status');
        $this->assertSame('0001', OrNumbers::peek()['or_no']);
    }

    public function test_a_changed_or_deleted_receipt_is_ticked_off_by_its_own_office(): void
    {
        $changed = $this->lost('0005', LostReceipts::CHANGED);
        $missing = $this->lost('0006');
        $elsewhere = DB::table('offices')->insertGetId(['office_name' => 'Other', 'imis_code' => 'OT', 'office_address' => 'A', 'contact_details' => 'N/A']);

        $this->actingAs(User::factory()->create(['office_id' => $elsewhere]));
        $this->assertSame([], $this->get('/or/restored')->viewData('page')['props']['receipts']);
        $this->post("/or/restored/{$changed}/done")->assertNotFound();

        $this->actingAs($officer = User::factory()->create(['office_id' => $this->office]));
        $this->post("/or/restored/{$missing}/done")->assertSessionHas('error');   // only entering it again closes it
        $this->post("/or/restored/{$changed}/done")->assertSessionHas('status');
        $this->assertDatabaseHas('restore_receipts', ['id' => $changed, 'done_by' => $officer->username]);
        $this->assertSame(['0006'], array_column($this->get('/or/restored')->viewData('page')['props']['receipts'], 'or_no'));
    }
}
