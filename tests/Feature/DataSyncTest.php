<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DataSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->administrator()->create());
        $this->withSession(['office_view' => self::homeOffice()]); // what it saves is for one office
        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION']);
    }

    private function receipt(string $no, string $date, float $amt, array $o = []): void
    {
        $h = OrHeader::forceCreate($o + ['office_id' => self::homeOffice(), 'or_no' => $no, 'or_date' => $date, 'or_date_original' => $date, 'payor' => '=SUM(A1)', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => $amt, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        DB::table('or_items')->insert(['office_id' => self::homeOffice(), 'header_id' => $h->id, 'or_no' => $no, 'or_date' => $date, 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION', 'descript' => 'D, "q"', 'amount' => $amt]);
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
        DB::table('collection_remarks')->insert(['office_id' => self::homeOffice(), 'collection_date' => '2026-07-05', 'fund_no' => '01', 'remarks' => 'busy day', 'created_by' => 'T']);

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

    /** A package of receipts: each is [header values, lines], laid over a good receipt of 5.00. */
    private function package(array ...$receipts): UploadedFile
    {
        $head = ['or_no' => '0001', 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'Ann', 'fund_no' => '01', 'total' => '5.00', 'trans_type' => '1', 'chk_bank' => '', 'chk_no' => '', 'chk_date' => '', 'col_off' => 'X', 'is_cancelled' => '0', 'cancelled_at' => '', 'created_by' => 'T', 'created_at' => '2026-07-01 08:00:00'];
        $line = ['or_no' => '0001', 'or_date' => '2026-07-01', 'fund_no' => '01', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION', 'descript' => '', 'amount' => '5.00'];
        $heads = $lines = '';
        foreach ($receipts as [$h, $ls]) {
            $h += $head;
            $heads .= implode(',', array_map(fn ($k) => $h[$k], array_keys($head)))."\n";
            foreach ($ls as $l) {
                $l += ['or_no' => $h['or_no']] + $line;
                $lines .= implode(',', array_map(fn ($k) => $l[$k], array_keys($line)))."\n";
            }
        }

        return $this->csv("##SECTION,or_headers,v1\n".implode(',', array_keys($head))."\n{$heads}##SECTION,or_items,v1\n".implode(',', array_keys($line))."\n{$lines}");
    }

    public static function badReceipts(): array
    {
        return [
            'future date' => [['or_date' => '2099-01-01'], [['or_date' => '2099-01-01']], 'after today'],
            'future original date' => [['or_date_original' => '2099-01-01'], [[]], 'after today'],
            'date that does not exist' => [['or_date' => '2026-02-31'], [['or_date' => '2026-02-31']], 'not a real date'],
            'date saved by a spreadsheet' => [['or_date' => '7/1/2026'], [['or_date' => '7/1/2026']], 'not a real date'],
            'bad cancellation time' => [['is_cancelled' => '1', 'cancelled_at' => 'yesterday-ish'], [[]], 'not a real date'],
            'number with other characters' => [['or_no' => '00 1!'], [[]], 'not a valid OR number'],
            'number too long' => [['or_no' => '00000000001'], [[]], 'not a valid OR number'],
            'unknown fund' => [['fund_no' => '77'], [['fund_no' => '77']], 'unknown fund'],
            'unknown mode of payment' => [['trans_type' => '9'], [[]], 'mode of payment'],
            'check without its details' => [['trans_type' => '2', 'chk_no' => '1'], [[]], 'Drawee Bank'],
            'payor too long' => [['payor' => str_repeat('A', 101)], [[]], 'too long'],
            'text a spreadsheet re-encoded' => [['payor' => "Pe\xF1a"], [[]], 'UTF-8'],
            'total that is not an amount' => [['total' => 'abc'], [[]], 'not an amount'],
            'negative line' => [[], [['amount' => '10.00'], ['amount' => '-5.00']], 'not an amount'],
            'no lines' => [[], [], 'no lines'],
            'line without a code' => [[], [['code' => '']], 'account code'],
            'line of another fund' => [[], [['fund_no' => '02']], 'different fund or date'],
            'lines that do not add up' => [['total' => '1000.00'], [['amount' => '1.00']], 'add up to 1.00'],
        ];
    }

    #[DataProvider('badReceipts')]
    public function test_a_receipt_that_cannot_be_right_is_refused_whole_and_the_rest_still_arrives(array $head, array $lines, string $why): void
    {
        $this->post('/sync/import', ['csv_file' => $this->package([$head, $lines], [['or_no' => '0002'], [[]]])])
            ->assertSessionHas('result', fn ($r) => $r['imported'] === 1 && count($r['errors']) === 1 && str_contains($r['errors'][0], $why));

        $this->assertSame(['0002'], DB::table('or_headers')->pluck('or_no')->all());
        $this->assertSame(['0002'], DB::table('or_items')->pluck('or_no')->all());
    }

    public function test_a_number_that_is_twice_in_the_file_is_refused_both_times(): void
    {
        $this->post('/sync/import', ['csv_file' => $this->package([['payor' => 'Ann'], [[]]], [['payor' => 'Bob'], [[]]])])
            ->assertSessionHas('result', fn ($r) => $r['imported'] === 0 && count($r['errors']) === 1 && str_contains($r['errors'][0], 'more than once'));
        $this->assertDatabaseCount('or_headers', 0);
    }

    public function test_a_line_without_its_receipt_is_never_added_to_a_receipt_already_here(): void
    {
        $this->receipt('0001', '2026-07-01', 5);
        $csv = "##SECTION,or_items,v1\nor_no,or_date,fund_no,code,nature,amount\n0001,2026-07-01,01,AUTH,AUTHENTICATION,900\n";

        $this->post('/sync/import', ['csv_file' => $this->csv($csv)])->assertSessionHas('result', fn ($r) => count($r['errors']) === 1);
        $this->assertDatabaseCount('or_items', 1);
    }

    public function test_a_number_outside_every_range_of_the_office_is_added_and_pointed_out(): void
    {
        DB::table('or_number_ranges')->insert(['office_id' => self::homeOffice(), 'range_start' => '0001', 'range_end' => '0099', 'current_no' => '0001', 'is_active' => 1, 'created_by' => 'T', 'source' => 'beginning']);

        $this->post('/sync/import', ['csv_file' => $this->package([[], [[]]], [['or_no' => '0500'], [[]]])])
            ->assertSessionHas('result', fn ($r) => $r['imported'] === 2 && $r['outsideRanges'] === ['0500']);
    }

    public function test_the_audit_log_names_every_receipt_an_import_added(): void
    {
        $this->post('/sync/import', ['csv_file' => $this->package([[], [[]]], [['or_no' => '0002'], [[]]])]);

        $this->assertSame('0001, 0002', json_decode(DB::table('audit_log')->where('event_type', 'import')->orderByDesc('id')->value('new_value'), true)['or_numbers']);
    }

    public function test_an_impossible_deposit_or_remark_is_reported_and_the_rest_still_arrives(): void
    {
        $mode = DB::table('deposit_modes')->value('code');
        $csv = "##SECTION,collection_deposits,v1\nid,collection_date,fund_no,deposit_date,mode_code,amount,remarks,created_by\n1,2026-02-31,01,2026-03-01,{$mode},5,,T\n2,2026-07-01,01,2026-07-02,{$mode},abc,,T\n3,2026-07-01,01,2026-07-02,{$mode},5,".str_repeat('r', 256).",T\n4,2026-07-01,01,2026-07-02,{$mode},5,,T\n"
            ."##SECTION,collection_remarks,v1\ncollection_date,fund_no,remarks,created_by\n2026-02-31,01,x,T\n2026-07-01,01,busy,T\n";

        $this->post('/sync/import', ['csv_file' => $this->csv($csv)])->assertSessionHas('result', fn ($r) => $r['depositsImported'] === 1 && $r['remarksImported'] === 1 && count($r['errors']) === 4);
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
