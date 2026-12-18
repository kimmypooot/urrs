<?php

namespace Tests\Feature;

use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
use App\Services\Reports\FundRemittance;
use App\Support\FundRemittancePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FundRemittanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['02' => 'TRUST', '03' => 'TRAINING', '04' => 'CFAG'] as $no => $name) {
            Fund::forceCreate(['fund_no' => $no, 'fund_desc' => $name, 'fund_acct' => 'A']);
        }
        $this->admin = User::factory()->administrator()->create();
    }

    private function classify(): void
    {
        $now = now();
        $exam = DB::table('collection_categories')->insertGetId(['name' => 'EXAM', 'sort_order' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $non = DB::table('collection_categories')->insertGetId(['name' => 'NON-EXAM', 'sort_order' => 2, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $sub = fn ($cat, $name, $order, $band = null) => DB::table('collection_subcategories')->insertGetId(['category_id' => $cat, 'name' => $name, 'sort_order' => $order, 'is_active' => 1, 'subtotal_group' => $band, 'created_at' => $now, 'updated_at' => $now]);
        $ppt = $sub($exam, 'PPT', 1, 'EXAM FEES');
        $comex = $sub($exam, 'COMEX', 2, 'EXAM FEES');
        $fine = $sub($non, 'FINES', 1);
        foreach ([['614-01', $exam, $ppt], ['614-03', $exam, $comex], ['679-01', $non, $fine]] as [$code, $c, $s]) {
            DB::table('account_codes')->insert(['fund_no' => '02', 'code' => $code, 'nature' => "N $code", 'category_id' => $c, 'subcategory_id' => $s]);
        }
    }

    private function line(string $orNo, string $fund, string $code, float $amount, ?string $descript = null, string $date = '2026-07-05', array $over = []): void
    {
        $or = OrHeader::forceCreate($over + ['or_no' => $orNo, 'or_date' => $date, 'or_date_original' => $date, 'payor' => 'X', 'fund_no' => $fund, 'fund_desc' => 'F', 'total' => $amount, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T']);
        OrItem::create(['header_id' => $or->id, 'or_no' => $orNo, 'or_date' => $date, 'fund_no' => $fund, 'fund_desc' => 'F', 'code' => $code, 'nature' => 'NAT '.$code, 'descript' => $descript, 'amount' => $amount]);
    }

    private function report(): array
    {
        return FundRemittance::for('2026-07-01', '2026-07-31');
    }

    public function test_trust_is_grouped_by_classification_with_subtotals_that_add_up_and_an_unclassified_code_is_shown(): void
    {
        $this->classify();
        DB::table('preset_fees')->insert(['fund_no' => '02', 'code' => '614-01', 'shrt_desc' => 'PPT CSE', 'amount' => 500]);
        $this->line('1', '02', '614-01', 1000);
        $this->line('2', '02', '614-03', 300);
        $this->line('3', '02', '679-01', 50);
        $this->line('4', '02', '999-99', 25);
        $this->line('5', '02', '614-01', 9999, null, '2026-08-01');   // outside the period
        $this->line('6', '02', '614-01', 9999, null, '2026-07-06', ['is_cancelled' => 1]);

        $trust = $this->report()['trust'];

        $this->assertSame(['EXAM', 'NON-EXAM', 'UNCLASSIFIED'], array_column($trust['sections'], 'label'));
        $this->assertSame([1300.0, 50.0, 25.0], array_column($trust['sections'], 'total'));
        // PPT and COMEX share one band, so the section has a single subtotal and no total row of its own.
        $this->assertSame(['EXAM FEES'], array_column($trust['sections'][0]['bands'], 'label'));
        $this->assertTrue($trust['sections'][0]['suppress_total']);
        $row = $trust['sections'][0]['bands'][0]['groups'][0]['rows'][0];
        $this->assertSame(['PPT CSE', 1000.0, 500.0, 2], [$row['label'], $row['total'], $row['rate'], $row['count']]);
        $this->assertSame(1375.0, $trust['grand']);
        $this->assertTrue($trust['reconciled']);
    }

    public function test_without_any_classification_trust_falls_back_to_the_code_prefix_groups(): void
    {
        $this->line('1', '02', '614-01', 100);
        $this->line('2', '02', '614-12-3', 40);
        $this->line('3', '02', '614-12-10', 10);
        $this->line('4', '02', '614-12-2', 20);
        $this->line('5', '02', '613-01', 7);

        $section = $this->report()['trust']['sections'][0];

        $this->assertSame('TRUST FUND COLLECTIONS', $section['label']);
        $this->assertSame(['PPT', 'SPECIAL ELIGIBILITIES', 'Others'], array_column($section['bands'], 'label'));
        $this->assertSame([20.0, 40.0, 10.0], array_column($section['bands'][1]['groups'][0]['rows'], 'total'));   // 614-12-2, -3, -10: natural order
        $this->assertSame(177.0, $this->report()['trust']['grand']);
    }

    public function test_training_merges_receipts_with_the_same_description_and_rate_and_splits_seminars_from_other_income(): void
    {
        DB::table('account_codes')->insert(['fund_no' => '03', 'code' => '622-01', 'nature' => 'SEMINAR FEES']);
        DB::table('preset_fees')->insert(['fund_no' => '03', 'code' => '622-01', 'shrt_desc' => 'ORA', 'amount' => 1000]);
        $this->line('1', '03', '622-01', 1000, 'Orientation Workshop');
        $this->line('2', '03', '622-01', 1000, 'ORIENTATION   workshop');
        $this->line('3', '03', '622-01', 1000, 'Orientation Workshop & Part 2');
        $this->line('4', '03', '500-01', 40, 'Sale of paper');

        $training = $this->report()['training'];

        $this->assertSame(['TRAINING/s CONDUCTED', 'OTHER INCOME'], array_column($training['groups'], 'label'));
        $seminar = $training['groups'][0]['rows'];
        $this->assertSame([2000.0, 1000.0], array_column($seminar, 'total'));
        $this->assertSame([2, 1], array_column($seminar, 'count'));
        $this->assertSame(['Orientation Workshop', 'Orientation Workshop & Part 2'], array_column($seminar, 'label'));
        $this->assertSame(3040.0, $training['total']);
        $this->assertNull($training['groups'][1]['rows'][0]['count']);   // no preset rate
    }

    public function test_cfag_rows_go_under_their_prefix_group_and_everything_else_under_other_receipts(): void
    {
        $this->line('1', '04', '642-01', 500, 'Rent');
        $this->line('2', '04', '632-01', 300, 'Services');
        $this->line('3', '04', '777-01', 5, 'Odd one');

        $cfag = $this->report()['cfag'];

        $this->assertSame(['INCOME FROM OPERATIONS', 'RENT INCOME', 'OTHER RECEIPTS'], array_column($cfag['groups'], 'label'));
        $this->assertSame(805.0, $cfag['total']);
    }

    public function test_only_an_administrator_may_open_it_and_an_empty_period_has_nothing_to_download(): void
    {
        $officer = User::factory()->create();
        $this->actingAs($officer)->get('/reports/fund-remittance')->assertForbidden();
        $this->actingAs($officer)->get('/reports/fund-remittance/pdf')->assertForbidden();

        $this->actingAs($this->admin)->get('/reports/fund-remittance?date_from=2026-07-01&date_to=2026-07-31')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Reports/FundRemittance')->where('hasData', false));
        $this->actingAs($this->admin)->get('/reports/fund-remittance/pdf?date_from=2026-07-01&date_to=2026-07-31')
            ->assertRedirect('/reports/fund-remittance?date_from=2026-07-01&date_to=2026-07-31');
    }

    public function test_the_pdf_is_a_pdf_with_a_page_per_fund_and_pages_for_a_long_list(): void
    {
        $this->line('1', '02', '614-01', 100);
        $this->line('2', '03', '622-01', 100, 'Training');
        $this->line('3', '04', '642-01', 100, 'Rent');

        $response = $this->actingAs($this->admin)->get('/reports/fund-remittance/pdf?date_from=2026-07-01&date_to=2026-07-31');
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame(3, preg_match_all('/\/Type \/Page\b/', $response->getContent()));

        for ($i = 0; $i < 70; $i++) {
            $this->line("L$i", '03', '622-01', 10, "Training number $i");
        }
        $long = (new FundRemittancePdf)->render([
            'from' => '2026-07-01', 'to' => '2026-07-31', 'report' => $this->report(), 'agencyName' => 'CSC',
            'prepared' => ['name' => 'A', 'designation' => 'B'], 'approved' => ['name' => 'C', 'designation' => 'D'], 'generatedBy' => 'T', 'generatedAt' => 'now',
        ]);
        $this->assertGreaterThan(3, preg_match_all('/\/Type \/Page\b/', $long));
    }
}
