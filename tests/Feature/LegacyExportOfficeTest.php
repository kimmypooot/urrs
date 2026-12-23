<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** A legacy export package holds one office's receipts: no other office may list, open or download it. */
class LegacyExportOfficeTest extends TestCase
{
    use RefreshDatabase;

    private int $leyte;

    private int $samar;

    private User $ana;

    private User $ben;

    private User $admin;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        // Packages go to a folder of the test's own, never among the real ones.
        $this->storage = sys_get_temp_dir().'/urrs-export-'.bin2hex(random_bytes(6));
        mkdir($this->storage);
        $this->app->useStoragePath($this->storage);

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        $this->leyte = $this->office('Leyte', 'LFO');
        $this->samar = $this->office('Samar', 'SFO');
        $this->cutoff($this->leyte, '2026-03-31');
        $this->cutoff($this->samar, '2026-03-31');
        $this->ana = User::factory()->create(['office_id' => $this->leyte]);
        $this->ben = User::factory()->create(['office_id' => $this->samar]);
        $this->admin = User::factory()->administrator()->create();
        $this->receipt('0001', $this->leyte);
        $this->receipt('0002', $this->samar);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function cutoff(int $office, string $date): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => "legacy_cutoff_date@{$office}"], ['setting_value' => $date]);
    }

    private function office(string $name, string $code): int
    {
        return DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $code, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    private function receipt(string $no, int $office): int
    {
        $h = OrHeader::forceCreate(['or_no' => $no, 'or_date' => '2026-04-10', 'or_date_original' => '2026-04-10', 'payor' => 'JUAN', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => 100, 'trans_type' => 1, 'col_off' => 'OFFICER', 'created_by' => 'T', 'office_id' => $office]);
        DB::table('or_items')->insert(['header_id' => $h->id, 'or_no' => $no, 'or_date' => '2026-04-10', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION', 'descript' => 'X', 'amount' => 100, 'office_id' => $office]);

        return $h->id;
    }

    private function page(User $by): array
    {
        return $this->actingAs($by)->get('/maintenance/legacy-export?from=2026-04-01&to=2026-04-30')->assertOk()->viewData('page')['props'];
    }

    /** Generates April's package as this person and returns its code. */
    private function export(User $by): string
    {
        $this->post('/maintenance/legacy-export/generate', [
            'from' => '2026-04-01', 'to' => '2026-04-30', 'fingerprint' => $this->page($by)['summary']['fingerprint'], 'confirm_reviewed' => 1, 'confirm_reexport' => 1,
        ])->assertRedirectContains('/maintenance/legacy-export/result/EXP-');

        return DB::table('legacy_exports')->orderByDesc('id')->value('export_code');
    }

    private function assertHidden(User $from, string $code): void
    {
        $this->actingAs($from)->get("/maintenance/legacy-export/result/{$code}")->assertRedirect('/maintenance/legacy-export');
        $this->get("/maintenance/legacy-export/download/{$code}")->assertRedirect('/maintenance/legacy-export');
        $this->get("/maintenance/legacy-export/download/{$code}?office_id={$this->leyte}")->assertRedirect('/maintenance/legacy-export');
        $this->assertSame([], $this->page($from)['history']);
        $this->assertDatabaseHas('legacy_exports', ['export_code' => $code, 'download_count' => 0]);
    }

    public function test_an_office_cannot_list_open_or_download_another_offices_export(): void
    {
        $code = $this->export($this->ana);

        $this->assertHidden($this->ben, $code);
        $this->assertDatabaseHas('legacy_exports', ['export_code' => $code, 'office_id' => $this->leyte]);
        $this->assertSame([$code], array_column($this->page($this->ana)['history'], 'export_code'));
        $this->get("/maintenance/legacy-export/download/{$code}")->assertOk()->assertDownload();
    }

    public function test_an_export_of_all_offices_is_for_administrators_only(): void
    {
        $code = $this->export($this->admin);

        $this->assertDatabaseHas('legacy_exports', ['export_code' => $code, 'office_id' => null]);
        $this->assertHidden($this->ana, $code);
        $this->assertHidden(User::factory()->create(['office_id' => null]), $code);
        $this->actingAs($this->admin)->get("/maintenance/legacy-export/download/{$code}")->assertOk()->assertDownload();
    }

    public function test_an_administrator_opens_any_offices_export_and_the_audit_names_that_office(): void
    {
        $code = $this->export($this->ana);

        $row = $this->page($this->admin)['history'][0];
        $this->assertSame([$code, 'Leyte'], [$row['export_code'], $row['office_name']]);
        $this->get("/maintenance/legacy-export/download/{$code}")->assertOk()->assertDownload();
        $this->assertDatabaseHas('audit_log', ['event_type' => 'legacy_export_download', 'record_key' => $code, 'office_id' => $this->leyte]);
    }

    public function test_only_the_offices_own_receipts_count_as_exported_before(): void
    {
        $this->export($this->ana);
        $this->receipt('0001', $this->samar); // the same number as Leyte's exported receipt, which the database allows

        $this->assertTrue($this->page($this->ben)['summary']['prior']['first_export']);
        $this->assertSame(['0001'], $this->page($this->ana)['summary']['prior']['previously_exported']);
    }

    public function test_a_receipt_sent_in_an_export_of_all_offices_still_warns_its_office_without_showing_that_export(): void
    {
        $this->export($this->admin);

        $prior = $this->page($this->ana)['summary']['prior'];
        $this->assertSame([false, [], ['0001']], [$prior['first_export'], $prior['same_period'], $prior['previously_exported']]);
    }

    public function test_each_offices_export_follows_its_own_cutoff_date(): void
    {
        $this->cutoff($this->samar, '2026-04-15');

        $this->assertNull($this->page($this->ana)['error']);
        $this->assertStringContainsString('April 15, 2026', $this->page($this->ben)['error']);
        // The office picked by an administrator, not the administrator's own.
        $boss = User::factory()->administrator()->create(['office_id' => $this->leyte]);
        $page = $this->actingAs($boss)->get("/maintenance/legacy-export?from=2026-04-01&to=2026-04-30&office_id={$this->samar}")->viewData('page')['props'];
        $this->assertSame('2026-04-15', $page['cutoff']);
    }

    public function test_an_export_of_all_offices_starts_after_every_offices_cutoff(): void
    {
        $this->cutoff($this->samar, '2026-04-15');
        $this->assertStringContainsString('April 15, 2026', $this->page($this->admin)['error']);

        $this->cutoff($this->samar, '');
        $this->assertStringContainsString('Samar', $this->page($this->admin)['error']);

        // An office with no receipts has nothing to be exported twice.
        $this->cutoff($this->samar, '2026-03-31');
        $this->office('Biliran', 'BFO');
        $this->assertNull($this->page($this->admin)['error']);
    }

    public function test_exports_made_before_get_the_office_of_their_receipts_only_when_it_is_one(): void
    {
        $one = $this->export($this->ana);
        $all = $this->export($this->admin);
        DB::table('legacy_exports')->update(['office_id' => null]);

        (require database_path('migrations/2026_12_24_000004_scope_legacy_exports_by_office.php'))->up();

        $this->assertSame([$one => $this->leyte, $all => null], DB::table('legacy_exports')->orderBy('id')->pluck('office_id', 'export_code')->all());
    }
}
