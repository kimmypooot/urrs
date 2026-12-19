<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->administrator()->create());
        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION']);
    }

    private function receipt(string $no, string $date, float $amt, array $o = []): void
    {
        $h = OrHeader::forceCreate($o + ['or_no' => $no, 'or_date' => $date, 'or_date_original' => $date, 'payor' => '=SUM(A1)', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => $amt, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        DB::table('or_items')->insert(['header_id' => $h->id, 'or_no' => $no, 'or_date' => $date, 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION', 'descript' => 'D, "q"', 'amount' => $amt]);
    }

    private function csv(string $body): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('x.csv', $body);
    }

    public function test_only_the_right_permissions_reach_sync_and_transfer(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::AlternateCashier]));
        foreach (['/sync', '/sync/export', '/maintenance/data', '/maintenance/data/export-codes'] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->post('/sync/import', [])->assertForbidden();
    }

    public function test_an_export_imports_back_without_changing_or_duplicating_anything(): void
    {
        $this->receipt('S-1', '2026-07-05', 100);
        $this->receipt('S-2', '2026-07-06', 50.5, ['is_cancelled' => 1]);
        $this->receipt('S-3', '2026-08-01', 9);
        DB::table('collection_remarks')->insert(['collection_date' => '2026-07-05', 'fund_no' => '01', 'remarks' => 'busy day', 'created_by' => 'T']);

        $csv = $this->get('/sync/export?date_from=2026-07-01&date_to=2026-07-31')->assertOk()->streamedContent();
        $this->assertStringContainsString('##SECTION,or_headers,v1', $csv);
        $this->assertStringNotContainsString('S-3', $csv);

        // same data: everything is skipped
        $this->post('/sync/import', ['csv_file' => $this->csv($csv)])->assertRedirect('/sync')->assertSessionHas('result', fn ($r) => $r['imported'] === 0 && $r['skipped'] === 2 && $r['remarksSkipped'] === 1);
        $this->assertSame(3, DB::table('or_headers')->count());

        // to an empty office: all arrives, cancelled flag and items included
        DB::table('or_items')->delete();
        DB::table('or_headers')->delete();
        DB::table('collection_remarks')->delete();
        $this->post('/sync/import', ['csv_file' => $this->csv($csv)])->assertSessionHas('result', fn ($r) => $r['imported'] === 2 && $r['remarksImported'] === 1 && $r['errors'] === []);
        $this->assertSame(2, DB::table('or_headers')->count());
        $this->assertSame(2, DB::table('or_items')->count());
        $this->assertSame(1, (int) DB::table('or_headers')->where('or_no', 'S-2')->value('is_cancelled'));
        $this->assertSame('D, "q"', DB::table('or_items')->where('or_no', 'S-1')->value('descript'));
        $this->assertSame('busy day', DB::table('collection_remarks')->value('remarks'));
        $this->assertDatabaseHas('audit_log', ['event_type' => 'import', 'table_name' => 'or_headers']);
    }

    public function test_an_empty_range_and_a_wrong_file_are_refused(): void
    {
        $this->get('/sync/export?date_from=2030-01-01')->assertRedirect('/sync')->assertSessionHas('error');
        $this->post('/sync/import', ['csv_file' => UploadedFile::fake()->createWithContent('x.txt', 'a')])->assertSessionHas('error');
    }

    public function test_a_bad_row_is_reported_and_the_rest_still_arrives(): void
    {
        $csv = "##SECTION,or_headers,v1\nor_no,or_date,payor,fund_no,total,trans_type,col_off,created_by\nB-1,2026-07-01,,01,5,1,X,T\nB-2,2026-07-01,Ann,01,5,1,X,T\n##SECTION,or_items,v1\nor_no,or_date,fund_no,code,nature,amount\nB-2,2026-07-01,01,AUTH,AUTHENTICATION,5\nZ-9,2026-07-01,01,AUTH,AUTHENTICATION,5\n";
        $this->post('/sync/import', ['csv_file' => $this->csv($csv)])->assertSessionHas('result', fn ($r) => $r['imported'] === 1 && count($r['errors']) === 2);
        $this->assertDatabaseHas('or_headers', ['or_no' => 'B-2']);
        $this->assertDatabaseMissing('or_headers', ['or_no' => 'B-1']);
    }

    public function test_codes_and_fees_export_and_merge_back_with_the_confirmation_word(): void
    {
        DB::table('preset_fees')->insert(['fund_no' => '01', 'code' => 'AUTH', 'shrt_desc' => 'AUTH', 'amount' => 50, 'need_payee' => 1, 'or_description' => "Authentication\nof records"]);
        $csv = $this->get('/maintenance/data/export-codes')->assertOk()->streamedContent();
        $this->assertStringContainsString('need_payee', $csv);

        DB::table('preset_fees')->delete();
        DB::table('account_codes')->delete();
        $this->post('/maintenance/data/import-codes', ['csv_codes' => $this->csv($csv), 'confirm' => 'nope'])->assertSessionHasErrors('confirm');
        $this->assertSame(0, DB::table('account_codes')->count());

        $this->post('/maintenance/data/import-codes', ['csv_codes' => $this->csv($csv), 'confirm' => 'MERGE'])->assertSessionHas('result', fn ($r) => $r['ok'] && $r['codesInserted'] === 1 && $r['feesInserted'] === 1);
        $this->assertSame(1, (int) DB::table('preset_fees')->value('need_payee'));
        $this->assertSame("Authentication\nof records", DB::table('preset_fees')->value('or_description'));

        // an old-format file (no flag columns) updates the amount and keeps the flag
        $old = "##SECTION,account_codes,v1\nfund_no,code,nature\n01,AUTH,AUTHENTICATION\n##SECTION,preset_fees,v1\nfund_no,code,shrt_desc,amount,need_payee\n01,AUTH,AUTH,75\n";
        $this->post('/maintenance/data/import-codes', ['csv_codes' => $this->csv($old), 'confirm' => 'MERGE'])->assertSessionHas('result', fn ($r) => $r['feesUpdated'] === 1);
        $this->assertEquals([75.0, 1], [(float) DB::table('preset_fees')->value('amount'), (int) DB::table('preset_fees')->value('need_payee')]);
        $this->assertSame("Authentication\nof records", DB::table('preset_fees')->value('or_description'));
    }

    public function test_a_wrong_row_in_a_codes_file_changes_nothing(): void
    {
        $bad = "##SECTION,account_codes,v1\nfund_no,code,nature\n01,NEW1,One\n99,NEW2,Two\n";
        $this->post('/maintenance/data/import-codes', ['csv_codes' => $this->csv($bad), 'confirm' => 'MERGE'])->assertSessionHas('result', fn ($r) => ! $r['ok'] && str_contains($r['errors'][0], "unknown fund '99'"));
        $this->assertSame(1, DB::table('account_codes')->count());
    }
}
