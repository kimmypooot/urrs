<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Services\DepositSummary;
use App\Support\DepositsPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DepositTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->administrator()->create());
        $this->withSession(['office_view' => self::homeOffice()]); // what it saves is for one office
        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        foreach (['EFT' => 'Electronic Fund Transfer', 'CHECK' => 'Check', 'CASH' => 'Cash', 'LDDAP' => 'LDDAP'] as $code => $label) {
            DB::table('deposit_modes')->insertOrIgnore(['code' => $code, 'label' => $label]);
        }
    }

    private function receipt(string $no, string $date, float $total, array $over = []): void
    {
        OrHeader::forceCreate($over + ['office_id' => self::homeOffice(), 'or_no' => $no, 'or_date' => $date, 'or_date_original' => $date, 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => $total, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
    }

    private function deposit(array $over = []): array
    {
        return $over + ['collection_date' => '2026-07-01', 'fund_no' => '01', 'deposit_date' => '2026-07-02', 'mode_code' => 'CASH', 'amount' => '300.00'];
    }

    public function test_a_collecting_officer_uses_deposits_but_a_regional_viewer_cannot(): void
    {
        $this->actingAs(User::factory()->create())->get('/deposits')->assertOk();

        $this->actingAs(User::factory()->create(['role' => UserRole::RegionalViewer]));

        $this->get('/deposits')->assertForbidden();
        $this->post('/deposits', $this->deposit())->assertForbidden();
    }

    public function test_the_page_pdf_and_csv_render(): void
    {
        $this->receipt('101', '2026-07-01', 300);

        $this->get('/deposits?from=2026-06-21&to=2026-07-20')->assertOk();
        $this->get('/deposits/pdf?from=2026-06-21&to=2026-07-20')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/deposits/csv?from=2026-06-21&to=2026-07-20')->assertOk();
    }

    public function test_collections_are_compared_with_deposits_and_cancelled_receipts_are_left_out(): void
    {
        foreach (['101', '102', '103', '105'] as $no) {
            $this->receipt($no, '2026-07-01', 100);
        }
        $this->receipt('104', '2026-07-01', 999, ['is_cancelled' => 1]);
        $this->post('/deposits', $this->deposit(['amount' => '250']));

        $row = DepositSummary::byFund('2026-07-01', '2026-07-01')[0]['rows'][0];

        $this->assertSame('101–103, 105', $row['or_range_display']);
        $this->assertSame(400.0, $row['total_collections']);
        $this->assertSame(250.0, $row['total_deposits']);
        $this->assertSame(-150.0, $row['daily_variance']);
        $this->assertSame('under', $row['status']);
    }

    public function test_a_deposit_keeps_the_details_its_mode_needs_and_audits_it(): void
    {
        $this->receipt('101', '2026-07-01', 300);

        $this->post('/deposits', $this->deposit(['mode_code' => 'EFT', 'meta' => ['source' => 'GCash', 'ref_no' => 'R-1', 'bank' => 'ignored']]))->assertSessionHasNoErrors();

        $id = DB::table('collection_deposits')->value('id');
        $this->assertEqualsCanonicalizing(['source' => 'GCash', 'ref_no' => 'R-1'], DB::table('deposit_metadata')->where('deposit_id', $id)->pluck('meta_value', 'meta_key')->all());
        $this->assertDatabaseHas('audit_log', ['event_type' => 'deposit_create', 'record_key' => (string) $id]);
    }

    public function test_the_details_of_a_non_cash_mode_are_required_and_the_amount_must_be_positive(): void
    {
        $this->post('/deposits', $this->deposit(['mode_code' => 'CHECK', 'meta' => ['bank' => 'LBP']]))->assertSessionHasErrors('meta.chk_no');
        $this->post('/deposits', $this->deposit(['amount' => '0']))->assertSessionHasErrors('amount');
        $this->post('/deposits', $this->deposit(['mode_code' => 'NOPE']))->assertSessionHasErrors('mode_code');
        $this->assertDatabaseCount('collection_deposits', 0);
    }

    public function test_a_deposit_is_edited_with_new_details_and_soft_deleted(): void
    {
        $this->receipt('101', '2026-07-01', 300);
        $this->post('/deposits', $this->deposit(['mode_code' => 'CHECK', 'meta' => ['bank' => 'LBP', 'chk_no' => '1']]));
        $id = DB::table('collection_deposits')->value('id');

        $this->put("/deposits/{$id}", ['deposit_date' => '2026-07-03', 'mode_code' => 'CASH', 'amount' => '300', 'meta' => ['bank' => 'x']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('collection_deposits', ['id' => $id, 'mode_code' => 'CASH', 'deposit_date' => '2026-07-03']);
        $this->assertDatabaseCount('deposit_metadata', 0);

        $this->delete("/deposits/{$id}");
        $this->assertDatabaseHas('collection_deposits', ['id' => $id, 'is_deleted' => 1]);
        $this->assertSame(0.0, DepositSummary::byFund('2026-07-01', '2026-07-01')[0]['rows'][0]['total_deposits']);
        $this->put("/deposits/{$id}", ['deposit_date' => '2026-07-03', 'mode_code' => 'CASH', 'amount' => '1'])->assertNotFound();
    }

    public function test_an_over_deposit_is_saved_with_a_warning(): void
    {
        $this->receipt('101', '2026-07-01', 100);

        $this->post('/deposits', $this->deposit(['amount' => '300']))->assertSessionHas('status', fn ($s) => str_contains($s, 'exceed total collections'));
        $this->assertDatabaseCount('collection_deposits', 1);
    }

    public function test_a_remark_is_saved_changed_cleared_and_refused_when_too_long(): void
    {
        $data = ['collection_date' => '2026-07-04', 'fund_no' => '01'];

        $this->post('/deposits/remarks', $data + ['remarks' => "  Holiday\r\nclosed "])->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Remarks saved'));
        $this->assertSame("Holiday\nclosed", DB::table('collection_remarks')->value('remarks'));

        $this->post('/deposits/remarks', $data + ['remarks' => "Holiday\nclosed"])->assertSessionHas('status', fn ($s) => str_starts_with($s, 'No change'));
        $this->post('/deposits/remarks', $data + ['remarks' => 'Moved'])->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Remarks updated'));
        $this->post('/deposits/remarks', $data + ['remarks' => str_repeat('x', 1001)])->assertSessionHasErrors('remarks');
        $this->assertSame('Moved', DB::table('collection_remarks')->value('remarks'));

        $this->post('/deposits/remarks', $data + ['clear' => true])->assertSessionHas('status', 'Remarks cleared.');
        $this->assertSame('', DB::table('collection_remarks')->value('remarks'));
        $this->assertDatabaseHas('audit_log', ['event_type' => 'collection_remark_cleared']);
    }

    public function test_a_remark_on_a_day_with_no_activity_is_listed_on_its_own(): void
    {
        $this->post('/deposits/remarks', ['collection_date' => '2026-07-04', 'fund_no' => '01', 'remarks' => 'Closed']);

        $this->assertSame([], DepositSummary::byFund('2026-07-01', '2026-07-10'));
        $this->assertCount(1, DepositSummary::remarkOnly('2026-07-01', '2026-07-10', '', []));
    }

    public function test_every_pdf_page_is_numbered_out_of_the_real_total(): void
    {
        $fund = fn (string $no, int $days, bool $agrees = true): array => [
            'fund_no' => $no, 'fund_desc' => 'FUND', 'subtotals' => ['total_collections' => 100.0 * $days, 'total_deposits' => 100.0 * $days, 'overall_variance' => 0.0],
            'reconciliation' => ['passed' => $agrees, 'difference' => 0.0],
            'rows' => array_map(fn (int $i) => [
                'collection_date' => date('Y-m-d', strtotime("2026-01-01 +{$i} days")), 'or_range_display' => '1 - 9', 'total_collections' => 100.0, 'total_deposits' => 100.0,
                'daily_variance' => 0.0, 'status' => 'balanced', 'has_deposits' => true,
                'deposits' => [['mode_label' => 'Cash', 'deposit_date' => '2026-01-02', 'amount' => 100.0, 'remarks' => '']],
            ], range(1, $days)),
        ];
        $sign = ['prepared' => ['name' => 'A', 'designation' => 'a'], 'approved' => ['name' => 'B', 'designation' => 'b']];
        $reports = ['no funds' => [], 'two funds' => [$fund('01', 14), $fund('02', 60)], 'a note that the figures disagree' => [$fund('01', 14, false)]];
        foreach (range(1, 60) as $days) {
            $reports["{$days} days"] = [$fund('01', $days)];
        }

        $wrong = [];
        foreach ($reports as $name => $byFund) {
            $pdf = DepositsPdf::render($byFund, ['total_collections' => 0, 'total_deposits' => 0, 'overall_variance' => 0], '2026-01-01', '2026-03-31', 'CSC', 'T', $sign);
            $pages = preg_match_all('~/Type /Page\b~', $pdf);
            preg_match_all('/Page \d+ of \d+/', $pdf, $m);
            if ($m[0] !== array_map(fn (int $n) => "Page {$n} of {$pages}", range(1, $pages))) {
                $wrong[] = $name;
            }
        }

        $this->assertSame([], $wrong);
    }
}
