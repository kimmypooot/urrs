<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
use App\Support\OrDescription;
use App\Support\SummaryPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SummaryCollectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL FUND', 'fund_acct' => 'A']);
        Fund::forceCreate(['fund_no' => '02', 'fund_desc' => 'FISCAL AUTONOMY (TRUST) RECEIPT FUND', 'fund_acct' => 'B']);
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => '613-01', 'nature' => 'CATALOGUE NAME']);
        $this->user = User::factory()->create();
    }

    private function line(string $orNo, string $fund, string $code, float $amount, ?string $descript = null, string $nature = '', array $over = []): void
    {
        $or = OrHeader::forceCreate($over + [
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'P', 'fund_no' => $fund, 'fund_desc' => $fund === '02' ? 'FISCAL AUTONOMY (TRUST) RECEIPT FUND' : 'GENERAL FUND',
            'total' => $amount, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        OrItem::create(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $orNo, 'or_date' => '2026-07-01', 'fund_no' => $fund, 'fund_desc' => 'G', 'code' => $code, 'nature' => $nature, 'descript' => $descript, 'amount' => $amount]);
    }

    private function props(string $q = '?date_from=2026-07-01&date_to=2026-07-31')
    {
        return $this->actingAs($this->user)->get('/reports/summary'.$q)->assertOk()->viewData('page')['props'];
    }

    public function test_it_totals_per_fund_code_and_description(): void
    {
        $this->line('1', '01', '614-01', 500, null, 'CERT');
        $this->line('2', '01', '614-01', 500, null, 'CERT');
        $this->line('3', '01', '614-01', 300, 'Special wording', 'CERT');   // same code, other wording: its own row
        $this->line('4', '02', '622-01', 1500, null, 'TRAINING');
        $this->line('5', '01', '614-01', 9, null, 'CERT', ['trans_type' => 1, 'or_date' => '2026-08-15']);   // outside

        $p = $this->props();

        $this->assertSame(['01', '02'], array_column($p['funds'], 'fund_no'));
        $this->assertSame([['code' => '614-01', 'description' => 'CERT', 'amount' => 1000.0], ['code' => '614-01', 'description' => 'Special wording', 'amount' => 300.0]], $p['funds'][0]['codes']);
        $this->assertSame(1300.0, $p['funds'][0]['total']);
        $this->assertSame('TRUST FUND', $p['funds'][1]['fund_desc']);
        $this->assertSame(2800.0, $p['grand']);
    }

    public function test_copy_counts_are_merged_and_the_name_falls_back_to_the_catalogue(): void
    {
        $this->line('1', '01', '613-01', 100, 'CERTIFICATION FEE (1 copy)');
        $this->line('2', '01', '613-01', 300, 'CERTIFICATION FEE (3 copies)');
        $this->line('3', '01', '613-01', 50);   // nothing typed, nothing saved: the catalogue name

        $codes = $this->props()['funds'][0]['codes'];

        $this->assertSame([['code' => '613-01', 'description' => 'CATALOGUE NAME', 'amount' => 50.0], ['code' => '613-01', 'description' => 'CERTIFICATION FEE', 'amount' => 400.0]], $codes);
    }

    public function test_cancelled_and_deleted_receipts_are_left_out(): void
    {
        $this->line('1', '01', 'a', 100, 'X');
        $this->line('2', '01', 'a', 200, 'X', '', ['is_cancelled' => 1]);
        $this->line('3', '01', 'a', 400, 'X', '', ['is_deleted' => 1]);

        $this->assertSame(100.0, $this->props()['grand']);
    }

    public function test_the_pdf_has_one_page_per_fund_and_an_empty_period_goes_back(): void
    {
        $this->line('1', '01', 'a', 100, 'X');
        $this->line('2', '02', 'b', 100, 'Y');

        $r = $this->actingAs($this->user)->get('/reports/summary/pdf?date_from=2026-07-01&date_to=2026-07-31');

        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('Page 2 of 2', $r->getContent());
        $this->assertStringContainsString('Type of Fund: TRUST FUND', $r->getContent());
        $this->actingAs($this->user)->get('/reports/summary/pdf?date_from=2027-01-01&date_to=2027-01-31')->assertRedirect('/reports/summary?date_from=2027-01-01&date_to=2027-01-31');
    }

    public function test_a_fund_with_more_rows_than_a_page_continues_with_the_total_on_the_last_page(): void
    {
        $codes = array_map(fn ($i) => ['code' => "6{$i}-01", 'description' => "Row {$i}", 'amount' => 1.0], range(1, 100));
        $pdf = (new SummaryPdf)->render([
            'agencyName' => 'CSC', 'from' => '2026-01-01', 'to' => '2026-01-31', 'funds' => [['fund_no' => '01', 'fund_desc' => 'GENERAL FUND', 'codes' => $codes, 'total' => 100.0]],
            'preparedName' => 'A', 'preparedDesig' => 'a', 'approvedName' => 'B', 'approvedDesig' => 'b', 'generatedBy' => 'T', 'generatedAt' => 'x',
        ]);

        $this->assertStringContainsString('Page 3 of 3', $pdf);
        $this->assertSame(1, substr_count($pdf, 'Fund Total'));
        $this->assertSame(3, substr_count($pdf, 'Type of Fund: GENERAL FUND'));   // the heading repeats on each page
        $this->assertStringContainsString('Row 100', $pdf);
    }

    public function test_without_copies_keeps_a_description_that_is_only_a_copy_count(): void
    {
        $this->assertSame('FEE', OrDescription::withoutCopies('FEE (2 copies)'));
        $this->assertSame('FEE', OrDescription::withoutCopies('FEE (1 copy)'));
        $this->assertSame('(2 copies)', OrDescription::withoutCopies('(2 copies)'));
        $this->assertSame('FEE (see 2 copies)', OrDescription::withoutCopies('FEE (see 2 copies)'));
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/reports/summary')->assertRedirect('/login');
        $this->get('/reports/summary/pdf')->assertRedirect('/login');
    }
}
