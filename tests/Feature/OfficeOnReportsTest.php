<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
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
}
