<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
use App\Services\CollectionAnalysis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Two offices' reports for the same dates must not look alike: every page, PDF, export and file name says whose it is. */
class OfficeOnReportsTest extends TestCase
{
    use RefreshDatabase;

    private const PERIOD = 'date_from=2026-07-01&date_to=2026-07-31';

    private int $leyte;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('settings')->updateOrInsert(['setting_key' => 'agency_name'], ['setting_value' => 'CIVIL SERVICE COMMISSION']);
        foreach (['01' => 'GENERAL FUND', '02' => 'TRUST FUND'] as $no => $name) {
            DB::table('funds')->updateOrInsert(['fund_no' => $no], ['fund_desc' => $name, 'fund_acct' => 'A']);
        }
        $this->leyte = $this->office('CSC Field Office - Leyte', 'LFO');
        $samar = $this->office('CSC Field Office - Samar', 'SFO');
        foreach ([$this->leyte, $samar] as $office) {
            foreach (['01', '02'] as $fund) {
                $no = $office.$fund;
                $or = OrHeader::forceCreate(['or_no' => $no, 'or_date' => '2026-07-01', 'or_date_original' => '2026-07-01', 'payor' => 'X', 'fund_no' => $fund, 'fund_desc' => 'F', 'total' => 500, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T', 'office_id' => $office]);
                OrItem::create(['office_id' => $office, 'header_id' => $or->id, 'or_no' => $no, 'or_date' => '2026-07-01', 'fund_no' => $fund, 'fund_desc' => 'F', 'code' => '500', 'nature' => 'EXAM FEE', 'descript' => 'EXAM FEE', 'amount' => 500]);
            }
        }
    }

    private function office(string $name, string $code): int
    {
        return DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $code, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    private function officer(): User
    {
        return User::factory()->create(['office_id' => $this->leyte]);
    }

    /** @return array<string, array{string}> */
    public static function pdfs(): array
    {
        return [
            'DCAR' => ['/reports/dcar/pdf?date=2026-07-01'],
            'detailed collection' => ['/reports/collection/pdf?'.self::PERIOD],
            'summary collection' => ['/reports/summary/pdf?'.self::PERIOD],
            'cash book' => ['/reports/cashbook/pdf?'.self::PERIOD],
            'fund remittance' => ['/reports/fund-remittance/pdf?'.self::PERIOD],
            'RAAF' => ['/reports/raaf/pdf?'.self::PERIOD],
            'collections and deposits' => ['/deposits/pdf?from=2026-07-01&to=2026-07-31'],
        ];
    }

    #[DataProvider('pdfs')]
    public function test_a_pdf_and_its_file_name_say_whose_it_is(string $url): void
    {
        $r = $this->actingAs($this->officer())->get($url)->assertOk();
        $searchable = ! str_contains($r->getContent(), '/FontFile2'); // the DCAR's embedded font stores glyphs, not letters
        $searchable && $this->assertStringContainsStringIgnoringCase('CSC Field Office - Leyte', $r->getContent());
        $this->assertStringContainsString('_LFO', $r->headers->get('Content-Disposition'));

        foreach ([User::factory()->administrator()->create(['office_id' => $this->leyte]), User::factory()->create(['role' => 'regional-viewer', 'office_id' => null])] as $sees) {
            if (str_starts_with($url, '/deposits') && ! $sees->role->can(Permission::Deposits)) {
                continue;
            }
            if (preg_match('~^(/reports/(?:dcar|raaf))/pdf\?(.*)$~', $url, $m)) {   // one office's forms only
                $this->actingAs($sees)->get($url)->assertRedirect($m[1].'?'.$m[2]);

                continue;
            }
            $r = $this->actingAs($sees)->get($url)->assertOk();
            $searchable && $this->assertStringContainsStringIgnoringCase('All offices', $r->getContent());
            $this->assertStringContainsString('_AllOffices', $r->headers->get('Content-Disposition'));
        }
    }

    public function test_the_pages_say_whose_report_it_is(): void
    {
        $this->actingAs($this->officer());
        foreach (['daily?date=2026-07-01', 'dcar?date=2026-07-01', 'collection?'.self::PERIOD, 'summary?'.self::PERIOD, 'fund-remittance?'.self::PERIOD, 'raaf?'.self::PERIOD] as $page) {
            $this->get('/reports/'.$page)->assertInertia(fn ($p) => $p->where('agency', 'CIVIL SERVICE COMMISSION — CSC Field Office - Leyte'));
        }
        $this->get('/reports/cashbook?'.self::PERIOD)->assertInertia(fn ($p) => $p->where('agency', 'CIVIL SERVICE COMMISSION')->where('officeName', 'CSC Field Office - Leyte'));
        $this->get('/reports/collection-analysis')->assertInertia(fn ($p) => $p->where('officeName', 'CSC Field Office - Leyte'));
    }

    public function test_the_office_picked_in_the_header_is_the_one_named(): void
    {
        $this->actingAs(User::factory()->administrator()->create())->withSession(['office_view' => $this->leyte])
            ->get('/reports/daily?date=2026-07-01')->assertInertia(fn ($p) => $p->where('agency', 'CIVIL SERVICE COMMISSION — CSC Field Office - Leyte'));
    }

    public function test_the_exports_say_whose_figures_they_are(): void
    {
        $this->actingAs($this->officer());

        $r = $this->get('/deposits/csv?from=2026-07-01&to=2026-07-31')->assertOk();
        $lines = array_map(fn ($l) => str_getcsv($l, ',', '"', '\\'), explode("\n", trim($r->streamedContent())));
        $this->assertSame('Office', array_pop($lines[0]));
        foreach (array_slice($lines, 1) as $line) {
            $this->assertSame([11, 'CSC Field Office - Leyte'], [count($line), end($line)]);
        }
        $this->assertStringContainsString('_LFO', $r->headers->get('Content-Disposition'));

        $r = $this->get('/reports/collection-analysis/csv?from=2026-07-01&to=2026-07-31')->assertOk();
        $this->assertStringContainsString("Office,\"CSC Field Office - Leyte\"\n", $r->streamedContent());
        $this->assertStringContainsString('_LFO', $r->headers->get('Content-Disposition'));
    }

    public function test_an_account_with_no_office_gets_only_the_agency(): void
    {
        $this->actingAs(User::factory()->create(['office_id' => null]))
            ->get('/reports/daily?date=2026-07-01')->assertInertia(fn ($p) => $p->where('agency', 'CIVIL SERVICE COMMISSION'));
    }

    /** The office each listed receipt shows, per report: null when the report has no office column. */
    private function officesListed(): array
    {
        $receipts = $this->get('/reports/daily?date=2026-07-01')->assertOk()->viewData('page')['props']['report'];
        $detailed = $this->get('/reports/collection?'.self::PERIOD)->assertOk()->viewData('page')['props'];
        $book = $this->get('/reports/cashbook?'.self::PERIOD)->assertOk()->viewData('page')['props'];
        $rows = CollectionAnalysis::transactions(CollectionAnalysis::filters(['from' => '2026-07-01', 'to' => '2026-07-31']), 1);
        $seen = fn (bool $shown, array $rows) => $shown ? array_values(array_unique(array_column($rows, 'office', 'or_no'))) : null;
        sort($rows);

        return [
            'daily' => $seen($receipts['by_office'], $receipts['receipts']),
            'detailed' => $seen($detailed['byOffice'], $detailed['rows']),
            'cash book' => $seen($book['byOffice'], array_filter($book['book'][0]['rows'], fn ($r) => $r['type'] === 'item')),
            'analysis' => $seen($this->get('/reports/collection-analysis')->viewData('page')['props']['byOffice'], $rows),
        ];
    }

    public function test_receipts_listed_for_all_offices_name_the_office_that_issued_them(): void
    {
        foreach ([User::factory()->administrator()->create(), User::factory()->create(['role' => 'regional-viewer', 'office_id' => null])] as $sees) {
            $this->actingAs($sees);
            $this->assertSame(array_fill_keys(['daily', 'detailed', 'cash book', 'analysis'], ['LFO', 'SFO']), $this->officesListed());
        }

        foreach (['/reports/collection/pdf?', '/reports/cashbook/pdf?'] as $url) {
            $pdf = $this->get($url.self::PERIOD)->assertOk()->getContent();
            foreach (['(Office)', '(LFO)', '(SFO)'] as $text) {
                $this->assertStringContainsString($text, $pdf);
            }
        }
    }

    public function test_one_offices_reports_have_no_office_column(): void
    {
        $none = array_fill_keys(['daily', 'detailed', 'cash book', 'analysis'], null);
        $this->actingAs($this->officer());
        $this->assertSame($none, $this->officesListed());
        foreach (['/reports/collection/pdf?', '/reports/cashbook/pdf?'] as $url) {
            $this->assertStringNotContainsString('(Office)', $this->get($url.self::PERIOD)->getContent());
        }

        $this->actingAs(User::factory()->administrator()->create())->withSession(['office_view' => $this->leyte]);
        $this->assertSame($none, $this->officesListed());
    }

    public function test_an_office_with_no_imis_code_is_listed_by_name(): void
    {
        DB::table('offices')->where('id', $this->leyte)->update(['imis_code' => null]);
        $this->actingAs(User::factory()->administrator()->create());

        $this->assertSame(['CSC Field Office - Leyte', 'SFO'], $this->officesListed()['detailed']);
        $this->get('/reports/collection/pdf?'.self::PERIOD)->assertOk();
    }

    public function test_two_offices_receipts_with_the_same_number_are_listed_apart(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        [$a, $b] = OrHeader::where('fund_no', '01')->orderBy('id')->get()->all();
        DB::table('or_headers')->whereIn('id', [$a->id, $b->id])->update(['or_no' => '777']);
        $extra = OrItem::where('header_id', $a->id)->first()->replicate();   // entered after the other office's receipt
        $extra->save();

        $rows = array_values(array_filter($this->get('/reports/collection?'.self::PERIOD)->viewData('page')['props']['rows'], fn ($r) => $r['fund_no'] === '01'));
        $this->assertSame(['LFO', '', 'SFO'], array_column($rows, 'office'));
        $this->assertSame(['777', '', '777'], array_column($rows, 'or_no'));
    }

    public function test_the_dcar_and_raaf_open_only_once_one_office_is_chosen(): void
    {
        $pages = ['/reports/dcar?date=2026-07-01' => 'Reports/Dcar', '/reports/raaf?'.self::PERIOD => 'Reports/Raaf'];
        foreach ([User::factory()->administrator()->create(), User::factory()->create(['role' => 'regional-viewer', 'office_id' => null])] as $sees) {
            $this->actingAs($sees)->withSession(['office_view' => null]);
            foreach ($pages as $url => $component) {
                $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component('Reports/ChooseOffice')->missing('funds')->missing('booklets'));
            }

            $this->post('/office-view', ['office_id' => $this->leyte]);
            foreach ($pages as $url => $component) {
                $this->get($url)->assertInertia(fn ($p) => $p->component($component)->where('agency', 'CIVIL SERVICE COMMISSION — CSC Field Office - Leyte'));
            }
        }

        $this->actingAs($this->officer());   // their own office: nothing to choose
        foreach ($pages as $url => $component) {
            $this->get($url)->assertInertia(fn ($p) => $p->component($component));
        }
    }

    public function test_the_signatories_are_the_chosen_offices_not_the_administrators_own(): void
    {
        $own = $this->office('CSC Field Office - Biliran', 'BFO');
        foreach ([$own => 'OWN PERSON', $this->leyte => 'LEYTE PERSON'] as $office => $name) {
            DB::table('signatories')->insert(['signat_name' => $name, 'designation' => 'D', 'office_id' => $office, 'is_active' => 1]);
            DB::table('settings')->updateOrInsert(['setting_key' => 'signatory_prepared_by@'.$office], ['setting_value' => $name]);
        }
        $this->actingAs(User::factory()->administrator()->create(['office_id' => $own]))->withSession(['office_view' => $this->leyte]);

        $this->get('/reports/dcar?date=2026-07-01')->assertInertia(fn ($p) => $p->where('signatories.prepared', ['name' => 'LEYTE PERSON', 'designation' => 'D']));
        $raaf = $this->get('/reports/raaf?'.self::PERIOD)->viewData('page')['props'];
        $this->assertSame(['LEYTE PERSON'], array_column(json_decode(json_encode($raaf['signatories']), true), 'signat_name'));
    }

    /** A remark by both offices for fund 01 on July 1 and July 9 (no receipts), and a deposit note by each. */
    private function remarksByBothOffices(): void
    {
        $samar = (int) DB::table('offices')->where('imis_code', 'SFO')->value('id');
        foreach ([$samar => 'Samar', $this->leyte => 'Leyte'] as $office => $name) {
            foreach (['2026-07-01' => 'bank closed', '2026-07-09' => 'holiday'] as $date => $text) {
                DB::table('collection_remarks')->insert(['office_id' => $office, 'collection_date' => $date, 'fund_no' => '01', 'remarks' => "{$name} {$text}", 'created_by' => 'T', 'updated_by' => 'T']);
            }
            foreach (["{$name} bank closed", 'Partial'] as $note) {   // the first repeats the office's remark
                DB::table('collection_deposits')->insert(['office_id' => $office, 'collection_date' => '2026-07-01', 'fund_no' => '01', 'deposit_date' => '2026-07-02', 'mode_code' => DB::table('deposit_modes')->value('code'), 'amount' => 10, 'remarks' => $note, 'created_by' => 'T']);
            }
        }
    }

    public function test_every_offices_remarks_are_shown_with_all_offices(): void
    {
        $this->remarksByBothOffices();
        $this->actingAs(User::factory()->administrator()->create());

        $daily = $this->get('/reports/daily?date=2026-07-01')->viewData('page')['props']['report']['remarks'];
        $this->assertSame([['LFO', 'Leyte bank closed', ['Partial']], ['SFO', 'Samar bank closed', ['Partial']]], array_map(fn ($r) => [$r['office'], $r['remark'], $r['deposit_notes']], $daily));

        $props = $this->get('/deposits?from=2026-07-01&to=2026-07-31')->viewData('page')['props'];
        $this->assertSame([
            ['LFO', 'Leyte bank closed', 'Leyte bank closed; Partial', ['Leyte bank closed', 'Partial']],
            ['SFO', 'Samar bank closed', 'Samar bank closed; Partial', ['Samar bank closed', 'Partial']],
        ], array_map(fn ($r) => [$r['office'], $r['remark'], $r['explanation'], array_column($r['deposits'], 'remarks')], $props['byFund'][0]['rows']));
        $this->assertSame([['LFO', 'Leyte holiday'], ['SFO', 'Samar holiday']], array_map(fn ($r) => [$r['office'], $r['remarks']], $props['remarkOnly']));

        $csv = $this->get('/deposits/csv?from=2026-07-01&to=2026-07-31')->streamedContent();
        $pdf = $this->get('/deposits/pdf?from=2026-07-01&to=2026-07-31')->getContent();
        foreach (['Leyte bank closed; Partial', 'Samar bank closed; Partial'] as $text) {
            $this->assertStringContainsString($text, $csv);
            $this->assertStringContainsString($text, $pdf);
        }
    }

    public function test_one_offices_remarks_are_its_own_and_carry_no_office(): void
    {
        $this->remarksByBothOffices();

        foreach ([[$this->officer(), []], [User::factory()->administrator()->create(), ['office_view' => $this->leyte]]] as [$user, $session]) {
            $this->actingAs($user)->withSession($session);
            $daily = $this->get('/reports/daily?date=2026-07-01')->viewData('page')['props']['report']['remarks'];
            $this->assertSame([['', 'Leyte bank closed', ['Partial']]], array_map(fn ($r) => [$r['office'], $r['remark'], $r['deposit_notes']], $daily));

            $props = $this->get('/deposits?from=2026-07-01&to=2026-07-31')->viewData('page')['props'];
            $row = $props['byFund'][0]['rows'][0];
            $this->assertSame(['Leyte bank closed', 'Leyte bank closed; Partial'], [$row['remark'], $row['explanation']]);
            $this->assertSame([['', 'Leyte holiday']], array_map(fn ($r) => [$r['office'], $r['remarks']], $props['remarkOnly']));
        }
    }

    public function test_one_offices_shortage_is_not_hidden_by_anothers_over_deposit(): void
    {
        $samar = (int) DB::table('offices')->where('imis_code', 'SFO')->value('id');
        foreach ([$this->leyte => 400, $samar => 600] as $office => $amount) {   // each collected 500
            DB::table('collection_deposits')->insert(['office_id' => $office, 'collection_date' => '2026-07-01', 'fund_no' => '01', 'deposit_date' => '2026-07-02', 'mode_code' => DB::table('deposit_modes')->value('code'), 'amount' => $amount, 'created_by' => 'T']);
        }
        $this->actingAs(User::factory()->administrator()->create());

        $props = $this->get('/deposits?from=2026-07-01&to=2026-07-31')->viewData('page')['props'];
        $fund = $props['byFund'][0];
        $this->assertTrue($props['byOffice']);
        $this->assertEquals([['LFO', 500, 400, -100, 'under'], ['SFO', 500, 600, 100, 'over']], array_map(fn ($r) => [$r['office'], $r['total_collections'], $r['total_deposits'], $r['daily_variance'], $r['status']], $fund['rows']));
        $this->assertEquals([1000, 1000, 0], [$fund['subtotals']['total_collections'], $fund['subtotals']['total_deposits'], $fund['subtotals']['overall_variance']]);
        $this->assertCount(2, $fund['remarks']['lines']);
        $this->assertStringStartsWith('07/01/2026 (LFO) — Under-deposit/shortage of ₱100.00.', $fund['remarks']['lines'][0]);

        $lines = array_map(fn ($l) => str_getcsv($l, ',', '"', '\\'), explode("\n", trim($this->get('/deposits/csv?from=2026-07-01&to=2026-07-31')->streamedContent())));
        $this->assertSame([['-100.00', 'CSC Field Office - Leyte'], ['100.00', 'CSC Field Office - Samar']], array_map(fn ($l) => [$l[7], $l[10]], array_slice($lines, 1, 2)));
        $this->assertSame('All offices', end($lines)[10]);

        $pdf = $this->get('/deposits/pdf?from=2026-07-01&to=2026-07-31')->getContent();
        foreach (['(Office)', '(LFO)', '(SFO)', '(-100.00)', '(+100.00)'] as $text) {
            $this->assertStringContainsString($text, $pdf);
        }

        $this->withSession(['office_view' => $this->leyte]);
        $props = $this->get('/deposits?from=2026-07-01&to=2026-07-31')->viewData('page')['props'];
        $this->assertFalse($props['byOffice']);
        $this->assertStringStartsWith('07/01/2026 — Under-deposit', $props['byFund'][0]['remarks']['lines'][0]);
        $this->assertStringNotContainsString('(Office)', $this->get('/deposits/pdf?from=2026-07-01&to=2026-07-31')->getContent());
    }
}
