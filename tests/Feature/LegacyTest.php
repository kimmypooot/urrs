<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Support\Legacy\DbfReader;
use App\Support\Legacy\DbfWriter;
use App\Support\Legacy\LegacyExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * Legacy System Export (ORREC/ORDET.DBF) and the first, non-writing steps of Legacy Data Import.
 * The import step itself and Undo run their own transactions, which cannot nest in the test's, so
 * they were checked against a copy of the real database instead.
 */
class LegacyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->administrator()->create());
        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        DB::table('settings')->updateOrInsert(['setting_key' => 'legacy_cutoff_date'], ['setting_value' => '2026-03-31']);
        $this->receipt('E-0001', '2026-04-10', 150.50);
        $this->receipt('E-0002', '2026-04-11', 99.50, ['descript' => str_repeat('D', 100)]);
    }

    protected function tearDown(): void
    {
        $this->rmdir(storage_path('app/legacy_exports'));
        $this->rmdir(storage_path('app/legacy_imports'));
        parent::tearDown();
    }

    private function rmdir(string $d): void
    {
        foreach (glob($d.'/{,.}*', GLOB_BRACE) ?: [] as $f) {
            if (basename($f) === '.' || basename($f) === '..') {
                continue;
            }
            is_dir($f) ? $this->rmdir($f) : @unlink($f);
        }
        @rmdir($d);
    }

    private function receipt(string $no, string $date, float $amount, array $line = []): void
    {
        $h = OrHeader::forceCreate(['office_id' => self::homeOffice(), 'or_no' => $no, 'or_date' => $date, 'or_date_original' => $date, 'payor' => 'JUAN', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => $amount, 'trans_type' => 1, 'col_off' => 'OFFICER', 'created_by' => 'T']);
        DB::table('or_items')->insert(['office_id' => self::homeOffice(), 'header_id' => $h->id, 'or_no' => $no, 'or_date' => $date, 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION', 'descript' => $line['descript'] ?? 'X', 'amount' => $amount]);
    }

    private function preview(): TestResponse
    {
        return $this->get('/maintenance/legacy-export?from=2026-04-01&to=2026-04-30');
    }

    public function test_only_those_with_the_permission_reach_export_and_import(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::AlternateCashier]));

        $this->get('/maintenance/legacy-export')->assertForbidden();
        $this->get('/maintenance/legacy-import')->assertForbidden();
        $this->post('/maintenance/legacy-import/upload')->assertForbidden();
        $this->get('/maintenance/legacy-import/undo-all')->assertForbidden();
    }

    public function test_the_preview_reconciles_and_flags_the_value_that_will_be_shortened(): void
    {
        $this->preview()->assertOk()->assertInertia(fn ($p) => $p->component('Legacy/Export')
            ->where('summary.orrec_count', 2)->where('summary.ordet_count', 2)->where('summary.total', 250)
            ->where('summary.reconciliation.passed', true)->where('summary.exportable', true)
            ->has('summary.truncations_acceptable', 1)->where('summary.truncations_acceptable.0.field', 'DESCRIPT'));
    }

    public function test_a_period_that_reaches_back_to_the_legacy_cutoff_is_refused(): void
    {
        $this->get('/maintenance/legacy-export?from=2026-03-31&to=2026-04-30')->assertOk()
            ->assertInertia(fn ($p) => $p->whereNull('summary')->where('error', fn ($e) => str_contains($e, 'double the totals')));

        DB::table('settings')->where('setting_key', 'legacy_cutoff_date')->update(['setting_value' => '']);
        $this->preview()->assertInertia(fn ($p) => $p->where('error', fn ($e) => str_contains($e, 'no Legacy Cutoff Date is set for')));
    }

    public function test_generating_needs_the_confirmations_and_a_matching_preview(): void
    {
        $fp = $this->preview()->viewData('page')['props']['summary']['fingerprint'];
        $post = ['from' => '2026-04-01', 'to' => '2026-04-30', 'fingerprint' => $fp];

        $this->post('/maintenance/legacy-export/generate', $post)->assertSessionHas('error', fn ($m) => str_contains($m, 'confirm that you reviewed') && str_contains($m, 'shortened'));
        $this->post('/maintenance/legacy-export/generate', ['fingerprint' => 'stale'] + $post + ['confirm_reviewed' => 1, 'confirm_shortened' => 1])->assertSessionHas('error', fn ($m) => str_contains($m, 'changed after you previewed'));
        $this->assertSame(0, DB::table('legacy_exports')->count());
    }

    public function test_a_generated_package_holds_the_two_dbf_files_with_the_receipts_and_is_downloadable(): void
    {
        $fp = $this->preview()->viewData('page')['props']['summary']['fingerprint'];
        $this->post('/maintenance/legacy-export/generate', ['from' => '2026-04-01', 'to' => '2026-04-30', 'fingerprint' => $fp, 'confirm_reviewed' => 1, 'confirm_shortened' => 1])
            ->assertRedirectContains('/maintenance/legacy-export/result/EXP-');

        $e = DB::table('legacy_exports')->first();
        $this->assertSame(['generated', 'passed', 2], [$e->status, $e->validation, (int) $e->orrec_count]);
        $this->assertSame(2, DB::table('legacy_export_items')->where('export_id', $e->id)->count());
        $this->assertDatabaseHas('audit_log', ['event_type' => 'legacy_export_generate', 'record_key' => $e->export_code]);
        $this->get('/maintenance/legacy-export/result/'.$e->export_code)->assertOk()->assertInertia(fn ($p) => $p->where('available', true)->has('files', 5));

        $res = $this->get('/maintenance/legacy-export/download/'.$e->export_code)->assertOk()->assertDownload();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($res->baseResponse->getFile()->getPathname()));
        $this->assertNotFalse($zip->locateName('URRS_IMPORT/ORREC.DBF'));
        $this->assertNotFalse($zip->locateName('URRS_IMPORT/APPEND.PRG'));
        $tmp = tempnam(sys_get_temp_dir(), 'dbf');
        file_put_contents($tmp, $zip->getFromName('URRS_IMPORT/ORREC.DBF'));
        $nos = [];
        foreach ((new DbfReader($tmp))->records() as $r) {
            $nos[] = trim($r['raw']['ORNO']);
        }
        @unlink($tmp);
        $this->assertSame(['E-0001', 'E-0002'], $nos);
        $this->assertSame('downloaded', DB::table('legacy_exports')->value('status'));

        // a second export of the same period warns and needs its own confirmation
        $again = $this->preview()->viewData('page')['props']['summary'];
        $this->assertFalse($again['prior']['first_export']);
        $this->post('/maintenance/legacy-export/generate', ['from' => '2026-04-01', 'to' => '2026-04-30', 'fingerprint' => $again['fingerprint'], 'confirm_reviewed' => 1, 'confirm_shortened' => 1])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'exported before'));
    }

    public function test_an_unknown_or_malformed_export_code_is_not_found(): void
    {
        foreach (['EXP-20260101-9999', 'x'] as $code) {
            $this->get('/maintenance/legacy-export/download/'.$code)->assertRedirect('/maintenance/legacy-export');
        }
    }

    public function test_the_dbf_files_written_read_back_exactly_with_the_legacy_layout(): void
    {
        $rows = [['ORNO' => 'A-1', 'ORDATE' => '2026-04-01', 'AGENCY' => 'CSC', 'PAYOR' => 'PEÑA', 'FUND_NO' => '01', 'FUNDDESC' => 'G', 'TOTAL' => 12.5, 'TRANSTYP' => 1, 'CHKBANK' => '', 'CHKNO' => '', 'CHKDATE' => null, 'MONO' => '', 'MODATE' => null, 'COLOFF' => 'X', 'CANCEL' => false]];
        $tmp = tempnam(sys_get_temp_dir(), 'dbf');
        file_put_contents($tmp, (new DbfWriter(LegacyExportService::ORREC_FIELDS))->build($rows));
        $r = iterator_to_array((new DbfReader($tmp))->records(), false);
        @unlink($tmp);

        $this->assertCount(1, $r);
        $this->assertSame('A-1', trim($r[0]['raw']['ORNO']));
        $this->assertSame('PEÑA', trim(mb_convert_encoding($r[0]['raw']['PAYOR'], 'UTF-8', 'Windows-1252')));
        $this->assertEquals(12.5, (float) $r[0]['raw']['TOTAL']);
    }

    public function test_the_import_pages_open_and_a_file_that_is_not_a_legacy_archive_is_refused(): void
    {
        $this->get('/maintenance/legacy-import')->assertOk()->assertInertia(fn ($p) => $p->component('Legacy/Import')->where('ready', true));
        $this->get('/maintenance/legacy-import/undo-all')->assertOk()->assertInertia(fn ($p) => $p->component('Legacy/UndoAll'));
        $this->get('/maintenance/legacy-import/999')->assertNotFound();

        $this->post('/maintenance/legacy-import/upload', ['source' => UploadedFile::fake()->createWithContent('x.zip', 'not a zip')])->assertSessionHas('error');
        $this->post('/maintenance/legacy-import/upload', ['source' => UploadedFile::fake()->createWithContent('x.txt', 'PK')])->assertSessionHas('error');
        $this->assertSame(0, DB::table('legacy_import_batches')->where('status', '<>', 'refused')->count());
    }

    public function test_a_legacy_archive_is_read_and_its_funds_are_offered_for_mapping(): void
    {
        $dir = sys_get_temp_dir().'/lg'.bin2hex(random_bytes(3));
        mkdir($dir);
        $head = [['ORNO' => 'L-1', 'ORDATE' => '2026-01-05', 'AGENCY' => 'A', 'PAYOR' => 'P', 'FUND_NO' => '01', 'FUNDDESC' => 'GENERAL', 'TOTAL' => 10, 'TRANSTYP' => 1, 'CHKBANK' => '', 'CHKNO' => '', 'CHKDATE' => null, 'MONO' => '', 'MODATE' => null, 'COLOFF' => 'C', 'CANCEL' => false]];
        $det = [['ORNO' => 'L-1', 'ORDATE' => '2026-01-05', 'FUND_NO' => '01', 'FUNDDESC' => 'GENERAL', 'CODE' => 'X', 'NATURE' => 'N', 'DESCRIPT' => '', 'AMOUNT' => 10, 'CANCEL' => false]];
        file_put_contents("$dir/orrec.dbf", (new DbfWriter(LegacyExportService::ORREC_FIELDS))->build($head));
        file_put_contents("$dir/ordet.dbf", (new DbfWriter(LegacyExportService::ORDET_FIELDS))->build($det));
        $zip = new ZipArchive;
        $zip->open("$dir/a.zip", ZipArchive::CREATE);
        $zip->addFile("$dir/orrec.dbf", 'DATA/orrec.dbf');
        $zip->addFile("$dir/ordet.dbf", 'DATA/ordet.dbf');
        $zip->close();

        $this->post('/maintenance/legacy-import/upload', ['source' => new UploadedFile("$dir/a.zip", 'a.zip', 'application/zip', null, true)])->assertRedirectContains('/maintenance/legacy-import/');
        $id = DB::table('legacy_import_batches')->max('id');
        $this->post("/maintenance/legacy-import/{$id}/folder", ['folder' => 'DATA'])->assertSessionHas('status');
        $this->get("/maintenance/legacy-import/{$id}")->assertOk()->assertInertia(fn ($p) => $p->component('Legacy/Batch')
            ->where('b.status', 'inspected')->where('b.source_files.funds.01.count', 1)->has('samples', 1)->where('samples.0.or_no', 'L-1'));

        $this->post("/maintenance/legacy-import/{$id}/cancel")->assertRedirect();
        $this->assertSame('cancelled', DB::table('legacy_import_batches')->where('id', $id)->value('status'));
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }
}
