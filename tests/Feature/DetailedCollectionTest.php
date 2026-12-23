<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
use App\Support\CollectionPdf;
use App\Support\FinancialPeriod;
use App\Support\OrNumberRanges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DetailedCollectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL FUND', 'fund_acct' => 'A']);
        Fund::forceCreate(['fund_no' => '02', 'fund_desc' => 'Fiscal Autonomy (Trust) Receipt Fund', 'fund_acct' => 'B']);
        $this->user = User::factory()->create();
    }

    private function receipt(string $orNo, string $date, array $lines, array $over = []): void
    {
        $or = OrHeader::forceCreate($over + [
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => $date, 'or_date_original' => $date, 'payor' => 'dela cruz, juan', 'fund_no' => '01', 'fund_desc' => 'X',
            'total' => array_sum(array_column($lines, 1)), 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        foreach ($lines as [$code, $amount]) {
            OrItem::create(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $orNo, 'or_date' => $date, 'fund_no' => $or->fund_no, 'fund_desc' => 'G', 'code' => $code, 'nature' => 'N', 'amount' => $amount]);
        }
    }

    private function props(string $query)
    {
        return $this->actingAs($this->user)->get('/reports/collection'.$query)->assertOk()->viewData('page')['props'];
    }

    public function test_it_lists_lines_with_the_receipt_details_on_the_first_only_and_totals_per_fund(): void
    {
        $this->receipt('0002', '2026-07-02', [['614-12-3', 200], ['614-12-4', 300]]);
        $this->receipt('0001', '2026-07-01', [['614-01', 500]]);
        $this->receipt('0003', '2026-07-03', [['622-01', 1500]], ['fund_no' => '02']);
        $this->receipt('0004', '2026-07-20', [['x', 999]]);   // outside the period

        $props = $this->props('?date_from=2026-07-01&date_to=2026-07-03');

        $this->assertSame(['0001', '0002', '', '0003'], array_column($props['rows'], 'or_no'));
        $this->assertSame(['DELA CRUZ, JUAN', 'DELA CRUZ, JUAN', '', 'DELA CRUZ, JUAN'], array_column($props['rows'], 'payor'));
        $this->assertSame([500.0, 500.0, null, 1500.0], array_column($props['rows'], 'total'));
        $this->assertSame(['2026-07-01', '2026-07-02', '', '2026-07-03'], array_column($props['rows'], 'date'));
        $this->assertSame(['01' => 1000.0, '02' => 1500.0], $props['grand']);
        $this->assertSame('TRUST FUND', $props['funds'][1]['fund_desc']);   // the long name is shortened
        $this->assertTrue($props['searched']);
    }

    public function test_cancelled_and_deleted_receipts_are_left_out(): void
    {
        $this->receipt('0001', '2026-07-01', [['a', 100]]);
        $this->receipt('0002', '2026-07-01', [['a', 200]], ['is_cancelled' => 1]);
        $this->receipt('0003', '2026-07-01', [['a', 400]], ['is_deleted' => 1]);

        $props = $this->props('?date_from=2026-07-01&date_to=2026-07-01');

        $this->assertSame(['0001'], array_column($props['rows'], 'or_no'));
        $this->assertSame(100.0, $props['grand']['01']);
    }

    public function test_the_period_defaults_to_the_current_reporting_period_and_dates_are_checked(): void
    {
        $props = $this->props('');
        $this->assertSame(array_values(FinancialPeriod::of()), [$props['from'], $props['to']]);
        $this->assertFalse($props['searched']);

        $this->actingAs($this->user)->get('/reports/collection?date_from=2026-07-05&date_to=2026-07-01')->assertSessionHasErrors('date_to');
        $this->actingAs($this->user)->get('/reports/collection?date_from=junk')->assertSessionHasErrors('date_from');
    }

    public function test_the_pdf_renders_and_certifies_the_receipts_on_it(): void
    {
        $this->receipt('0001', '2026-07-01', [['a', 100]]);
        $this->receipt('0002', '2026-07-01', [['a', 100]]);
        $this->receipt('0005', '2026-07-01', [['a', 100]]);   // a gap: two runs, not 0001-0005

        $response = $this->actingAs($this->user)->get('/reports/collection/pdf?date_from=2026-07-01&date_to=2026-07-01');

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('Nos. 0001 - 0002 and 0005', $response->getContent());
        $this->assertStringNotContainsString('0001 - 0005', $response->getContent());
        $this->assertStringStartsWith('attachment', $this->actingAs($this->user)->get('/reports/collection/pdf?date_from=2026-07-01&date_to=2026-07-01&download=1')->headers->get('Content-Disposition'));
    }

    /** @return array<string, array{int, int, int}> rows, gaps between OR numbers, pages */
    public static function reportSizes(): array
    {
        return [
            'all on one page' => [5, 1, 1],
            'certification on a page of its own' => [28, 1, 2],
            'several pages of rows, then the certification' => [56, 1, 3],
            'certification below the last rows' => [30, 1, 2],
            'OR numbers that run over several pages' => [1400, 2, 0],
        ];
    }

    #[DataProvider('reportSizes')]
    public function test_every_pdf_page_is_numbered_out_of_the_real_total_and_has_the_footer(int $rows, int $step, int $expected): void
    {
        $numbers = array_map(fn ($i) => (string) (11900000 + $i * $step), range(1, $rows));
        $pdf = (new CollectionPdf)->render([
            'from' => '2026-07-01', 'to' => '2026-07-31', 'agencyName' => 'CSC', 'funds' => [['fund_no' => '01', 'fund_desc' => 'GENERAL FUND']],
            'rows' => array_map(fn ($no) => ['date' => 'Jul. 01, 2026', 'or_no' => $no, 'payor' => 'X', 'total' => 1.0, 'code' => 'a', 'fund_no' => '01', 'amount' => 1.0], $numbers),
            'grandByFund' => ['01' => (float) $rows], 'orRanges' => OrNumberRanges::group($numbers),
            'preparedName' => 'A', 'preparedDesig' => 'a', 'approvedName' => 'B', 'approvedDesig' => 'b', 'generatedBy' => 'T', 'generatedAt' => 'x',
        ]);

        $pages = preg_match_all('~/Type /Page\b~', $pdf);
        $this->assertGreaterThan($expected ? $expected - 1 : (int) ceil($rows / 28) + 1, $pages);
        $expected && $this->assertSame($expected, $pages);
        preg_match_all('/Page (\d+) of (\d+)/', $pdf, $m);
        $this->assertSame(range(1, $pages), array_map('intval', $m[1]));
        $this->assertSame([(string) $pages], array_values(array_unique($m[2])));
        $this->assertSame($pages, substr_count($pdf, 'Generated by: T'));
    }

    public function test_the_pdf_of_an_empty_period_goes_back_to_the_page(): void
    {
        $this->actingAs($this->user)->get('/reports/collection/pdf?date_from=2026-07-01&date_to=2026-07-01')
            ->assertRedirect('/reports/collection?date_from=2026-07-01&date_to=2026-07-01');
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/reports/collection')->assertRedirect('/login');
        $this->get('/reports/collection/pdf')->assertRedirect('/login');
    }

    public function test_certification_names_runs_of_numbers_not_the_periods_min_to_max(): void
    {
        $g = OrNumberRanges::group(['0005', '0001', '0002', '0003', '0003', 'X-1']);

        $this->assertSame([['0001', '0003'], ['0005', '0005'], ['X-1', 'X-1']], $g['ranges']);
        $this->assertSame(['0003'], $g['duplicates']);
        $this->assertSame('which Official Receipt Nos. 0001 - 0003, 0005, and X-1 were actually issued by me in acknowledgement', OrNumberRanges::clause($g['ranges']));
        $this->assertSame('which Official Receipt No. 7 was actually issued by me in acknowledgement', OrNumberRanges::clause(OrNumberRanges::group(['7'])['ranges']));
        $this->assertSame([], OrNumberRanges::group([])['ranges']);
    }

    public function test_the_reporting_periods_at_the_ends_of_the_year(): void
    {
        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-01-20'], FinancialPeriod::of('2026-01-05'));
        $this->assertSame(['from' => '2026-01-21', 'to' => '2026-02-20'], FinancialPeriod::of('2026-01-21'));
        $this->assertSame(['from' => '2026-10-21', 'to' => '2026-11-20'], FinancialPeriod::of('2026-11-20'));
        $this->assertSame(['from' => '2026-11-21', 'to' => '2026-12-31'], FinancialPeriod::of('2026-11-21'));
        $this->assertSame(['from' => '2026-11-21', 'to' => '2026-12-31'], FinancialPeriod::of('2026-12-31'));
    }
}
