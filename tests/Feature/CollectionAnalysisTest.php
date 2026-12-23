<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Services\CollectionAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CollectionAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->administrator()->create());
        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION']);
        DB::table('preset_fees')->insert(['fund_no' => '01', 'code' => 'AUTH', 'shrt_desc' => 'AUTH', 'amount' => 50]);
    }

    private function line(string $no, string $date, string $descript, float $amount, array $over = [], array $lineOver = []): void
    {
        $h = OrHeader::forceCreate($over + ['office_id' => self::homeOffice(), 'or_no' => $no, 'or_date' => $date, 'or_date_original' => $date, 'payor' => 'X', 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'total' => $amount, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        DB::table('or_items')->insert($lineOver + ['office_id' => self::homeOffice(), 'header_id' => $h->id, 'or_no' => $no, 'or_date' => $date, 'fund_no' => '01', 'fund_desc' => 'GENERAL', 'code' => 'AUTH', 'nature' => 'AUTHENTICATION', 'descript' => $descript, 'amount' => $amount]);
    }

    private function f(array $o = []): array
    {
        return CollectionAnalysis::filters($o + ['from' => '2026-07-01', 'to' => '2026-07-31']);
    }

    public function test_an_administrator_and_an_officer_may_open_it(): void
    {
        $this->get('/reports/collection-analysis?from=2026-07-01&to=2026-07-31')->assertOk();
        $this->get('/reports/collection-analysis/csv')->assertOk();

        $this->actingAs(User::factory()->create());
        $this->get('/reports/collection-analysis')->assertOk();
    }

    public function test_copy_counts_group_as_one_service_and_copies_come_from_the_unit_fee(): void
    {
        $this->line('1', '2026-07-01', 'AUTHENTICATION OF ELIG. (1 copy)', 50);
        $this->line('2', '2026-07-02', 'AUTHENTICATION OF ELIG. (10 copies)', 500);
        $this->line('3', '2026-07-03', 'SDC TRACK 1 (May 4-7, 2026)', 75);

        $a = CollectionAnalysis::build($this->f());

        $this->assertSame(625.0, $a['kpis']['amount']);
        $this->assertSame(3, $a['kpis']['receipts']);
        $this->assertSame(11.0, $a['kpis']['units']); // 1 + 10; 75 is not a multiple of 50
        $this->assertSame(1, $a['kpis']['units_unknown_lines']);
        $this->assertEqualsCanonicalizing(['AUTHENTICATION OF ELIG.', 'SDC TRACK 1 (May 4-7, 2026)'], array_column($a['services'], 'grp_key'));
        $this->assertTrue($a['reconciles']);
    }

    public function test_sql_and_php_agree_on_the_service_name(): void
    {
        $raw = ['AUTHENTICATION OF ELIG. (1 copy)', 'X (10 COPIES)', 'LEGAL RESEARCH FEE (LRF)', 'CLLEV April 15-16, 2026 (1 LESS 20%)'];
        foreach ($raw as $i => $d) {
            $this->line((string) $i, '2026-07-01', $d, 10);
        }

        $sql = CollectionAnalysis::serviceOptions($this->f());

        $this->assertEqualsCanonicalizing(array_map([CollectionAnalysis::class, 'normalizeService'], $raw), $sql);
    }

    public function test_cancelled_and_deleted_receipts_and_other_periods_are_left_out(): void
    {
        $this->line('1', '2026-07-01', 'A', 100);
        $this->line('2', '2026-07-02', 'A', 900, ['is_cancelled' => 1]);
        $this->line('3', '2026-07-03', 'A', 900, ['is_deleted' => 1]);
        $this->line('4', '2026-08-03', 'A', 900);

        $this->assertSame(100.0, CollectionAnalysis::summary($this->f())['amount']);
    }

    public function test_filters_by_fund_mode_and_service_and_the_previous_period_is_compared(): void
    {
        $this->line('1', '2026-07-10', 'A', 100, ['trans_type' => 5]);
        $this->line('2', '2026-07-11', 'B', 40);
        $this->line('3', '2026-06-10', 'A', 50);

        $this->assertSame(100.0, CollectionAnalysis::summary($this->f(['mode' => '5']))['amount']);
        $this->assertSame(40.0, CollectionAnalysis::summary($this->f(['service' => 'B']))['amount']);
        $this->assertSame(0.0, CollectionAnalysis::summary($this->f(['fund' => '99']))['amount']);
        $this->assertSame('', $this->f(['mode' => '9'])['mode']);

        $c = CollectionAnalysis::build($this->f())['comparison'];
        $this->assertSame('2026-06-30', $c['to']);
        $this->assertSame(50.0, $c['previous']);
        $this->assertSame('higher', $c['direction']);
        $this->assertSame(180.0, $c['percent']);
    }

    public function test_grain_and_a_swapped_range(): void
    {
        $this->assertSame('day', CollectionAnalysis::grain('2026-07-01', '2026-07-31'));
        $this->assertSame('week', CollectionAnalysis::grain('2026-01-01', '2026-12-31'));
        $this->assertSame('month', CollectionAnalysis::grain('2024-01-01', '2026-12-31'));
        $f = CollectionAnalysis::filters(['from' => '2026-07-31', 'to' => '2026-07-01']);
        $this->assertSame(['2026-07-01', '2026-07-31'], [$f['from'], $f['to']]);
    }

    public function test_the_transactions_page_and_csv_render(): void
    {
        $this->line('1', '2026-07-01', 'A', 100);

        $this->assertCount(1, CollectionAnalysis::transactions($this->f(), 1));
        $this->get('/reports/collection-analysis?from=2026-07-01&to=2026-07-31')->assertOk();
        $this->get('/reports/collection-analysis/csv?from=2026-07-01&to=2026-07-31')->assertOk()->assertDownload();
    }
}
