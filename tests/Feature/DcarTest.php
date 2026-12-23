<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DcarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL FUND', 'fund_acct' => 'A']);
        Fund::forceCreate(['fund_no' => '680', 'fund_desc' => 'TRUST FUND', 'fund_acct' => 'B']);   // a numeric key: PHP turns it into an int
        $this->user = User::factory()->create(['username' => 'cashier']);
    }

    private function receipt(string $orNo, string $fund, float $total, array $over = []): void
    {
        OrHeader::forceCreate($over + [
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'P', 'fund_no' => $fund, 'fund_desc' => 'X',
            'total' => $total, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
    }

    private function day(): void
    {
        $this->receipt('0001', '01', 1000);
        $this->receipt('0002', '01', 250.50);
        $this->receipt('0003', '01', 400, ['is_cancelled' => 1]);   // uses a number, records nothing
        $this->receipt('0004', '680', 300);
        $this->receipt('0005', '680', 99, ['is_deleted' => 1]);     // gone
    }

    private function cashCount(): array
    {
        return [
            '01' => ['qty_1000' => 1, 'qty_200' => 1, 'qty_50' => 1, 'check_count' => 1, 'check_amount' => 0.5],  // 1250.50 counted
            '680' => ['qty_100' => 2, 'eft_count' => 1, 'eft_amount' => 50],   // 250 counted
        ];
    }

    private function save(array $counts, string $remarks = '')
    {
        return $this->actingAs($this->user)->post('/reports/dcar', ['date' => '2026-07-01', 'counts' => $counts, 'remarks' => $remarks]);
    }

    public function test_the_page_lists_the_funds_with_the_system_side(): void
    {
        $this->day();

        $this->actingAs($this->user)->get('/reports/dcar?date=2026-07-01')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Dcar')
            ->where('funds.0', ['fund_no' => '01', 'fund_desc' => 'GENERAL FUND', 'or_from' => '0001', 'or_to' => '0003', 'or_count' => 3, 'total_recorded' => 1250.5])
            ->where('funds.1.fund_no', '680')
            ->where('funds.1.or_count', 1)
            ->where('report', null)
            ->where('denoms.qty_1000', 1000));
    }

    public function test_saving_recomputes_status_per_fund_and_overall(): void
    {
        $this->day();

        // The browser's own totals are not even accepted: only the count is.
        $this->save($this->cashCount())->assertRedirect('/reports/dcar?date=2026-07-01');

        $this->assertDatabaseHas('dcar_reports', ['collection_date' => '2026-07-01', 'grand_recorded' => 1550.50, 'grand_counted' => 1500.50, 'grand_variance' => -50.00, 'grand_status' => 'SHORT', 'prepared_by' => 'cashier']);
        $this->assertDatabaseHas('dcar_fund_counts', ['fund_no' => '01', 'total_cash' => 1250.00, 'total_noncash' => 0.50, 'total_counted' => 1250.50, 'sys_recorded' => 1250.50, 'status' => 'BALANCED', 'variance' => 0.00, 'sys_or_count' => 3]);
        $this->assertDatabaseHas('dcar_fund_counts', ['fund_no' => '680', 'total_counted' => 250.00, 'variance' => -50.00, 'status' => 'SHORT']);
        $this->assertDatabaseHas('audit_log', ['event_type' => 'dcar_created', 'username' => 'cashier']);
    }

    public function test_an_over_count_and_a_centavo_of_float_noise(): void
    {
        $this->receipt('0001', '01', 0.30);

        $this->save(['01' => ['check_count' => 1, 'check_amount' => 0.1 + 0.2]]);   // 0.30000000000000004
        $this->assertDatabaseHas('dcar_fund_counts', ['fund_no' => '01', 'status' => 'BALANCED']);

        $this->save(['01' => ['qty_5' => 1]]);
        $this->assertDatabaseHas('dcar_fund_counts', ['fund_no' => '01', 'status' => 'OVER', 'variance' => 4.70]);
    }

    public function test_saving_again_replaces_the_report_and_says_updated(): void
    {
        $this->day();
        $this->save($this->cashCount());
        $this->save(['01' => ['qty_1000' => 2]], 'recounted');

        $this->assertSame(1, DB::table('dcar_reports')->count());
        $this->assertSame(2, DB::table('dcar_fund_counts')->count());   // rows replaced, not added
        $this->assertDatabaseHas('dcar_reports', ['remarks' => 'recounted', 'updated_by' => 'cashier', 'prepared_by' => 'cashier']);
        $this->assertDatabaseHas('audit_log', ['event_type' => 'dcar_updated']);
        $this->actingAs($this->user)->get('/reports/dcar?date=2026-07-01')->assertInertia(fn (Assert $p) => $p->where('saved.01.qty_1000', 2)->where('report.remarks', 'recounted'));
    }

    public function test_a_fund_that_is_not_in_the_days_receipts_is_ignored(): void
    {
        $this->receipt('0001', '01', 10);

        $this->save(['01' => ['qty_10' => 1], '680' => ['qty_1000' => 9]]);

        $this->assertSame(['01'], DB::table('dcar_fund_counts')->pluck('fund_no')->all());
    }

    public function test_bad_input_is_refused(): void
    {
        $this->actingAs($this->user)->post('/reports/dcar', ['date' => 'x'])->assertSessionHasErrors('date');
        $this->save(['01' => ['qty_1' => 'lots']])->assertSessionHasErrors('counts.01.qty_1');
        $this->save(['01' => ['qty_1' => -1]])->assertSessionHasErrors('counts.01.qty_1');
        $this->save([], str_repeat('x', 256))->assertSessionHasErrors('remarks');
        $this->assertSame(0, DB::table('dcar_reports')->count());
    }

    public function test_the_pdf_is_built_from_the_count_and_includes_remarks_from_the_database(): void
    {
        $this->day();
        DB::table('collection_remarks')->insert(['office_id' => self::homeOffice(), 'collection_date' => '2026-07-01', 'fund_no' => '01', 'remarks' => 'Holiday notice', 'created_by' => 'T']);
        DB::table('settings')->updateOrInsert(['setting_key' => 'signatory_prepared_by@'.self::homeOffice()], ['setting_value' => 'JUAN DELA CRUZ']);
        DB::table('signatories')->insert(['office_id' => self::homeOffice(), 'signat_name' => 'JUAN DELA CRUZ', 'designation' => 'Cashier']);

        $response = $this->actingAs($this->user)->get('/reports/dcar/pdf?'.http_build_query(['date' => '2026-07-01', 'counts' => $this->cashCount()]));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertGreaterThan(5000, strlen($response->getContent()));
        $this->actingAs($this->user)->get('/reports/dcar/pdf')->assertSessionHasErrors('date');
    }

    public function test_the_pdf_of_a_day_with_no_receipts_still_renders(): void
    {
        $this->actingAs($this->user)->get('/reports/dcar/pdf?date=2026-07-02')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/reports/dcar')->assertRedirect('/login');
        $this->post('/reports/dcar')->assertRedirect('/login');
        $this->get('/reports/dcar/pdf')->assertRedirect('/login');
    }
}
