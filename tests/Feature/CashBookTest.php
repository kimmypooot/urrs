<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
use App\Support\CashBookPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CashBookTest extends TestCase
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

    private function line(string $orNo, string $date, string $fund, float $amount, ?string $descript = 'DESC', string $code = 'x', array $over = []): void
    {
        $or = OrHeader::forceCreate($over + [
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => $date, 'or_date_original' => $date, 'payor' => 'dela cruz', 'fund_no' => $fund, 'fund_desc' => $fund === '02' ? 'FISCAL AUTONOMY (TRUST) RECEIPT FUND' : 'GENERAL FUND',
            'total' => $amount, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        OrItem::create(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $orNo, 'or_date' => $date, 'fund_no' => $fund, 'fund_desc' => 'G', 'code' => $code, 'nature' => '', 'descript' => $descript, 'amount' => $amount]);
    }

    private function props(string $q = '?date_from=2026-07-01&date_to=2026-07-31')
    {
        return $this->actingAs($this->user)->get('/reports/cashbook'.$q)->assertOk()->viewData('page')['props'];
    }

    public function test_rows_are_grouped_by_fund_and_day_with_totals_and_blanked_repeats(): void
    {
        $this->line('2', '2026-07-01', '01', 200, 'B');
        $this->line('1', '2026-07-01', '01', 100, 'A');
        $this->line('3', '2026-07-02', '01', 50, 'C');
        $this->line('4', '2026-07-01', '02', 900, 'T');
        $this->line('9', '2026-08-30', '01', 1, 'outside');

        $book = $this->props()['book'];

        $this->assertSame(['01', '02'], array_column($book, 'fund_no'));
        $this->assertSame(['GENERAL', 'TRUST'], array_column($book, 'col_label'));
        $this->assertSame('TRUST FUND', $book[1]['fund_desc']);
        $this->assertSame(
            [['item', '2026-07-01', '1'], ['item', '', '2'], ['subtotal', null, null], ['item', '2026-07-02', '3'], ['subtotal', null, null], ['grandtotal', null, null]],
            array_map(fn ($r) => [$r['type'], $r['date'] ?? null, $r['or_no'] ?? null], $book[0]['rows'])
        );
        $this->assertSame([300.0, 50.0, 350.0], [$book[0]['rows'][2]['amount'], $book[0]['rows'][4]['amount'], $book[0]['rows'][5]['amount']]);
        $this->assertSame('Total on TRUST FUND :', $book[1]['rows'][1]['desc']);
        $this->assertSame('GRAND TOTAL for the period July 1 to July 31, 2026 :', $book[0]['grand_label']);
    }

    public function test_a_second_line_of_a_receipt_leaves_the_payor_blank_and_the_catalogue_name_fills_in(): void
    {
        $this->line('1', '2026-07-01', '01', 100, 'FIRST');
        OrItem::create(['office_id' => self::homeOffice(), 'header_id' => OrHeader::first()->id, 'or_no' => '1', 'or_date' => '2026-07-01', 'fund_no' => '01', 'fund_desc' => 'G', 'code' => '613-01', 'nature' => '', 'descript' => null, 'amount' => 25]);

        $rows = $this->props()['book'][0]['rows'];

        $this->assertSame(['DELA CRUZ', ''], [$rows[0]['payor'], $rows[1]['payor']]);
        $this->assertSame(['FIRST', 'CATALOGUE NAME'], [$rows[0]['desc'], $rows[1]['desc']]);
    }

    public function test_cancelled_and_deleted_receipts_are_left_out_and_a_fund_can_be_chosen(): void
    {
        $this->line('1', '2026-07-01', '01', 100);
        $this->line('2', '2026-07-01', '01', 200, 'D', 'x', ['is_cancelled' => 1]);
        $this->line('3', '2026-07-01', '01', 400, 'D', 'x', ['is_deleted' => 1]);
        $this->line('4', '2026-07-01', '02', 800);

        $this->assertSame(100.0, $this->props()['book'][0]['total']);
        $only = $this->props('?date_from=2026-07-01&date_to=2026-07-31&fund_no=02');
        $this->assertSame(['02'], array_column($only['book'], 'fund_no'));
        $this->assertSame('02', $only['fundNo']);
    }

    public function test_the_header_names_the_approving_officer_and_the_signed_in_persons_office(): void
    {
        $this->user->forceFill(['office_id' => null])->save();
        DB::table('settings')->updateOrInsert(['setting_key' => 'signatory_approved_by'], ['setting_value' => 'REY UY']);
        $id = DB::table('offices')->insertGetId(['office_name' => 'CSC Field Office-Eastern Samar', 'office_address' => 'x', 'contact_details' => 'x', 'status' => 'active']);
        DB::table('signatories')->insert(['signat_name' => 'REY UY', 'designation' => 'Director II', 'office_id' => $id]);

        $this->assertSame('', $this->props()['officeName']);   // no office: blank, never a made-up city

        DB::table('settings')->updateOrInsert(['setting_key' => "signatory_approved_by@{$id}"], ['setting_value' => 'REY UY']);
        $this->user->forceFill(['office_id' => $id])->save();
        $props = $this->props();

        $this->assertSame(['name' => 'REY UY', 'designation' => 'Director II'], $props['officer']);
        $this->assertSame('CSC Field Office-Eastern Samar', $props['officeName']);
    }

    public function test_the_pdf_renders_and_an_empty_one_goes_back(): void
    {
        $this->line('1', '2026-07-01', '01', 100);

        $r = $this->actingAs($this->user)->get('/reports/cashbook/pdf?date_from=2026-07-01&date_to=2026-07-31');
        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('Printing: All Types of Funds', $r->getContent());
        $this->assertStringContainsString('Printing: Fund 01', $this->actingAs($this->user)->get('/reports/cashbook/pdf?date_from=2026-07-01&date_to=2026-07-31&fund_no=01')->getContent());
        $this->actingAs($this->user)->get('/reports/cashbook/pdf?date_from=2027-01-01&date_to=2027-01-31&fund_no=02')
            ->assertRedirect('/reports/cashbook?date_from=2027-01-01&date_to=2027-01-31&fund_no=02');
    }

    public function test_pages_hold_35_rows_and_tall_rows_count_for_more(): void
    {
        $item = fn ($i, $desc = 'Short') => ['type' => 'item', 'date' => '', 'or_no' => (string) $i, 'payor' => 'P', 'desc' => $desc, 'amount' => 1.0];
        $render = fn (array $rows) => (new CashBookPdf)->render([
            'from' => '2026-07-01', 'to' => '2026-07-31', 'agencyName' => 'A', 'officerName' => 'O', 'officerDesig' => 'D', 'officeName' => 'X', 'fundLabel' => 'All Types of Funds', 'generatedBy' => 'T', 'generatedAt' => 'now',
            'funds' => [['fund_no' => '01', 'fund_desc' => 'GENERAL FUND', 'col_label' => 'GENERAL', 'total' => 1.0, 'grand_label' => 'G', 'rows' => $rows]],
        ]);

        $this->assertStringContainsString('Page 1 of 1', $render(array_map($item, range(1, 35))));   // exactly a page
        $this->assertStringContainsString('Page 2 of 2', $render(array_map($item, range(1, 36))));

        $tall = str_repeat('Long wrapped description text ', 8);   // several lines in the description column
        $this->assertStringContainsString('Page 5 of 5', $render(array_map(fn ($i) => $item($i, $tall), range(1, 35))));   // 25.7mm each = 5 units, 7 per page; counted as one row each it would be a single page
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/reports/cashbook')->assertRedirect('/login');
        $this->get('/reports/cashbook/pdf')->assertRedirect('/login');
    }
}
