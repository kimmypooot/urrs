<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Services\Reports\Raaf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaafTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        $this->user = User::factory()->administrator()->create();
        $this->withSession(['office_view' => self::homeOffice()]); // what it saves is for one office
    }

    private function range(string $start, ?string $end, string $received, string $source = 'receipt'): void
    {
        DB::table('or_number_ranges')->insert(['office_id' => self::homeOffice(), 'range_start' => $start, 'range_end' => $end, 'received_date' => $received, 'source' => $source, 'current_no' => $start, 'created_by' => 'T']);
    }

    private function receipt(string $no, string $date, float $total = 100, array $over = []): void
    {
        OrHeader::forceCreate($over + ['office_id' => self::homeOffice(), 'or_no' => $no, 'or_date' => $date, 'or_date_original' => $date, 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => $total, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
    }

    public function test_a_booklet_shows_what_it_started_with_received_issued_and_has_left(): void
    {
        $this->range('1001', '1100', '2026-06-01', 'beginning');   // 100 numbers, 20 issued before July
        $this->range('2001', '2050', '2026-07-10');                // received in July
        $this->range('3001', '3010', '2026-09-01');                // received after the period: not in it
        foreach (range(1001, 1020) as $n) {
            $this->receipt((string) $n, '2026-06-15');
        }
        foreach ([1021, 1022, 1023] as $n) {
            $this->receipt((string) $n, '2026-07-05');
        }
        $this->receipt('1024', '2026-07-06', 100, ['is_cancelled' => 1]);   // used a number all the same
        $this->receipt('1025', '2026-07-07', 100, ['is_deleted' => 1]);     // deleted: does not count

        $rows = Raaf::booklets('2026-07-01', '2026-07-31');

        $this->assertCount(2, $rows);
        $first = $rows[0];
        $this->assertSame([80, '1021', '1100'], [$first['beg_qty'], $first['beg_from'], $first['beg_to']]);
        $this->assertSame([0, null], [$first['rec_qty'], $first['rec_from']]);   // a beginning balance is not a receipt
        $this->assertSame([4, '1021', '1024'], [$first['iss_qty'], $first['iss_from'], $first['iss_to']]);
        $this->assertSame([76, '1025', '1100'], [$first['end_qty'], $first['end_from'], $first['end_to']]);

        $second = $rows[1];
        $this->assertSame([0, 50, '2001', '2050'], [$second['beg_qty'], $second['rec_qty'], $second['rec_from'], $second['rec_to']]);
        $this->assertSame([50, '2001', '2050'], [$second['end_qty'], $second['end_from'], $second['end_to']]);
    }

    public function test_a_period_with_no_activity_has_no_rows(): void
    {
        $this->range('1001', '1100', '2026-06-01', 'beginning');
        foreach (range(1001, 1100) as $n) {
            $this->receipt((string) $n, '2026-06-15');   // used up before the period
        }

        $this->assertSame([], Raaf::booklets('2026-07-01', '2026-07-31'));
    }

    public function test_summary_lists_every_fund_leaves_out_cancelled_and_sums_deposits_by_mode(): void
    {
        Fund::forceCreate(['fund_no' => '02', 'fund_desc' => 'TRUST', 'fund_acct' => 'B']);
        $this->receipt('1', '2026-07-01', 100);
        $this->receipt('2', '2026-07-02', 50, ['is_cancelled' => 1]);
        $this->receipt('3', '2026-08-01', 999);
        foreach (['CASH', 'CHECK', 'EFT'] as $code) {
            DB::table('deposit_modes')->insertOrIgnore(['code' => $code, 'label' => $code]);
        }
        foreach ([['01', 'cash', 60], ['01', 'CHECK', 40], ['01', 'EFT', 5]] as [$fund, $mode, $amount]) {
            DB::table('collection_deposits')->insert(['office_id' => self::homeOffice(), 'fund_no' => $fund, 'collection_date' => '2026-07-01', 'deposit_date' => '2026-07-02', 'mode_code' => $mode, 'amount' => $amount, 'created_by' => 'T']);
        }

        $summary = Raaf::summary('2026-07-01', '2026-07-31');

        $this->assertSame(['01', '02'], array_column($summary['rows'], 'fund_no'));
        $this->assertSame([100.0, 60.0, 40.0, 5.0, 0.0, 105.0], [$summary['rows'][0]['total_collections'], $summary['rows'][0]['dep_cash'], $summary['rows'][0]['dep_check'], $summary['rows'][0]['dep_eft'], $summary['rows'][0]['dep_lddap'], $summary['rows'][0]['dep_total']]);
        $this->assertSame(0.0, $summary['rows'][1]['total_collections']);
        $this->assertSame([100.0, 105.0], [$summary['total']['total_collections'], $summary['total']['dep_total']]);
    }

    public function test_saving_twice_keeps_one_row_for_the_period_and_is_audited(): void
    {
        $dir = DB::table('signatories')->insertGetId(['office_id' => self::homeOffice(), 'signat_name' => 'A DIRECTOR', 'designation' => 'Director II']);
        $url = '/reports/raaf';
        $data = ['date_from' => '2026-07-01', 'date_to' => '2026-07-31', 'director_id' => $dir, 'remarks' => '  first  '];

        $this->actingAs($this->user)->post($url, $data)->assertRedirect('/reports/raaf?date_from=2026-07-01&date_to=2026-07-31');
        $this->actingAs($this->user)->post($url, ['remarks' => 'second'] + $data)->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('raaf_reports')->count());
        $row = DB::table('raaf_reports')->first();
        $this->assertSame(['second', $dir, null], [$row->remarks, $row->director_id, $row->preparer_id]);
        $this->assertSame(2, AuditEntry::where('event_type', 'raaf_save')->count());

        $props = $this->actingAs($this->user)->get('/reports/raaf?date_from=2026-07-01&date_to=2026-07-31')->viewData('page')['props'];
        $this->assertTrue($props['saved']);
        $this->assertSame('second', $props['form']['remarks']);
    }

    public function test_a_collecting_officer_can_open_it(): void
    {
        $this->actingAs(User::factory()->create())->get('/reports/raaf')->assertOk();
    }

    public function test_a_bad_period_or_unknown_signatory_is_refused(): void
    {
        $this->actingAs($this->user)->post('/reports/raaf', ['date_from' => '2026-07-31', 'date_to' => '2026-07-01'])->assertSessionHasErrors('date_to');
        $this->actingAs($this->user)->post('/reports/raaf', ['date_from' => '2026-07-01', 'date_to' => '2026-07-31', 'director_id' => 999])->assertSessionHasErrors('director_id');
        $this->assertSame(0, DB::table('raaf_reports')->count());
    }

    public function test_the_pdf_is_landscape_and_names_the_saved_signatories(): void
    {
        $dir = DB::table('signatories')->insertGetId(['office_id' => self::homeOffice(), 'signat_name' => 'A DIRECTOR', 'designation' => 'Director II']);
        $this->actingAs($this->user);
        Raaf::save('2026-07-01', '2026-07-31', 'Noted.', $dir, null, 'T');

        $response = $this->actingAs($this->user)->get('/reports/raaf/pdf?date_from=2026-07-01&date_to=2026-07-31');

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/MediaBox \[0 0 84\d(\.\d+)? 59\d/', $response->getContent());   // A4 landscape
        $this->assertStringContainsString('A DIRECTOR', $response->getContent());
    }
}
