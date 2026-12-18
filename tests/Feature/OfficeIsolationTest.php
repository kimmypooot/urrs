<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\User;
use App\Services\OfficeFunds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * URRS is one hub for every office: what one office issues, numbers and reports
 * is never seen or touched by another.
 */
class OfficeIsolationTest extends TestCase
{
    use RefreshDatabase;

    private int $leyte;

    private int $samar;

    private User $ana;

    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();

        Fund::forceCreate(['fund_no' => '01', 'fund_desc' => 'GENERAL', 'fund_acct' => 'A']);
        DB::table('account_codes')->insert(['fund_no' => '01', 'code' => '100', 'nature' => 'GENERAL FEE']);
        $this->leyte = $this->office('Leyte', 'LFO');
        $this->samar = $this->office('Samar', 'SFO');
        $this->ana = User::factory()->create(['office_id' => $this->leyte]);
        $this->ben = User::factory()->create(['office_id' => $this->samar]);
    }

    private function office(string $name, string $code): int
    {
        return DB::table('offices')->insertGetId(['office_name' => $name, 'imis_code' => $code, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    private function range(int $office, string $start = '0001'): void
    {
        DB::table('or_number_ranges')->insert(['range_start' => $start, 'range_end' => '0099', 'current_no' => $start, 'is_active' => 1, 'created_by' => 'T', 'office_id' => $office]);
    }

    private function issue(User $by, array $over = [])
    {
        return $this->actingAs($by)->post('/or', $over + [
            'or_no' => '', 'or_date' => now()->toDateString(), 'fund_no' => '01', 'payor' => 'doe, jane', 'col_off' => 'rey uy', 'trans_type' => 1,
            'items' => [['code' => '100', 'nature' => 'GENERAL FEE', 'descript' => 'GENERAL FEE', 'amount' => 150, 'origin' => 'user', 'qty' => 1]], 'payees' => [],
        ]);
    }

    public function test_each_office_numbers_its_own_receipts_from_its_own_range(): void
    {
        $this->range($this->leyte, '0001');
        $this->range($this->samar, '0001');

        $this->issue($this->ana)->assertSessionHas('status');
        $this->issue($this->ben)->assertSessionHas('status');

        $this->assertSame([['0001', $this->leyte], ['0001', $this->samar]], OrHeader::withoutGlobalScopes()->orderBy('office_id')->get(['or_no', 'office_id'])->map(fn ($r) => [$r->or_no, $r->office_id])->all());
    }

    public function test_an_office_cannot_list_open_or_change_another_offices_receipt(): void
    {
        $this->range($this->leyte);
        $this->issue($this->ana);
        $or = OrHeader::withoutGlobalScopes()->sole();

        $this->actingAs($this->ben)->get('/or')->assertOk()->assertInertia(fn ($p) => $p->where('receipts.total', 0));
        $this->actingAs($this->ben)->get("/or/{$or->id}")->assertNotFound();
        $this->actingAs($this->ben)->post("/or/{$or->id}/cancel", ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->ana)->get("/or/{$or->id}")->assertOk();
    }

    public function test_an_office_does_not_see_another_offices_ranges_or_collections(): void
    {
        $ana = User::factory()->administrator()->create(['office_id' => $this->leyte]);
        $ben = User::factory()->administrator()->create(['office_id' => $this->samar]);
        $this->range($this->leyte);
        $this->issue($this->ana);

        $this->actingAs($ben)->get('/maintenance/or-ranges')->assertOk()->assertInertia(fn ($p) => $p->where('ranges', []));
        $this->actingAs($ana)->get('/maintenance/or-ranges')->assertOk()->assertInertia(fn ($p) => $p->has('ranges', 1));
    }

    public function test_someone_with_no_office_cannot_issue_once_offices_exist(): void
    {
        $this->range($this->leyte);
        $stray = User::factory()->create(['office_id' => null]);

        $this->issue($stray)->assertSessionHas('error');
        $this->assertSame(0, OrHeader::withoutGlobalScopes()->count());
    }

    public function test_a_regional_viewer_reads_every_office_or_one_and_cannot_issue(): void
    {
        $this->range($this->leyte);
        $this->range($this->samar);
        $this->issue($this->ana);
        $this->issue($this->ben);
        $viewer = User::factory()->create(['role' => UserRole::RegionalViewer, 'office_id' => null]);

        $this->actingAs($viewer);
        $this->assertSame(2, OrHeader::count());

        request()->query->set('office_id', (string) $this->samar);
        $this->assertSame(1, OrHeader::count());
        $this->actingAs($viewer)->get('/or')->assertForbidden();
    }

    public function test_a_regional_viewer_picks_the_office_shown_and_an_officer_cannot(): void
    {
        $viewer = User::factory()->create(['role' => UserRole::RegionalViewer, 'office_id' => null]);

        $this->actingAs($viewer)->post('/office-view', ['office_id' => $this->samar])->assertSessionHas('office_view', $this->samar);
        $this->actingAs($viewer)->post('/office-view', ['office_id' => ''])->assertSessionMissing('office_view');
        $this->actingAs($viewer)->post('/office-view', ['office_id' => 99999])->assertSessionHasErrors('office_id');

        $this->actingAs($viewer)->withSession(['office_view' => $this->samar])->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('officeView.current', $this->samar)->has('officeView.offices'));

        $this->actingAs($this->ana)->post('/office-view', ['office_id' => $this->samar])->assertForbidden();
        $this->actingAs($this->ana)->get('/dashboard')->assertInertia(fn ($page) => $page->where('officeView', null));
    }

    public function test_the_receipts_list_names_the_office_for_viewers_and_filters_by_it(): void
    {
        $this->range($this->leyte);
        $this->range($this->samar);
        $this->issue($this->ana);
        $this->issue($this->ben);
        $admin = User::factory()->administrator()->create(['office_id' => null]);
        $all = $this->actingAs($admin)->get('/or')->viewData('page')['props'];
        $this->assertCount(2, $all['receipts']['data']);
        $this->assertEqualsCanonicalizing(['Leyte', 'Samar'], array_column($all['receipts']['data'], 'office'));

        $one = $this->actingAs($admin)->get('/or?office_id='.$this->samar)->viewData('page')['props'];
        $this->assertCount(1, $one['receipts']['data']);

        $this->assertNull($this->actingAs($this->ana)->get('/or')->viewData('page')['props']['receipts']['data'][0]['office']);
    }

    public function test_the_issue_form_names_the_office_being_issued_for(): void
    {
        $issue = $this->actingAs($this->ana)->get('/or/create')->viewData('page')['props']['issue'];

        $this->assertSame('Leyte', $issue['issuingFor']);
    }

    public function test_an_administrator_issues_for_another_office_and_the_audit_says_so(): void
    {
        $this->range($this->samar);
        $admin = User::factory()->administrator()->create(['office_id' => null]);

        $this->issue($admin, ['office_id' => $this->samar])->assertSessionHasNoErrors();

        $or = OrHeader::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->samar, $or->office_id);
        $audit = DB::table('audit_log')->latest('id')->first();
        $this->assertStringContainsString('Samar', json_encode($audit));
        $this->assertStringContainsString($admin->username, json_encode($audit));

        $this->issue($this->ana, ['office_id' => $this->samar]);
        $this->assertSame(0, OrHeader::withoutGlobalScopes()->where('office_id', $this->leyte)->count());
    }

    public function test_a_test_office_stays_out_of_the_all_offices_list_but_shows_when_picked(): void
    {
        $test = $this->office('TEST OFFICE', 'TEST');
        DB::table('offices')->where('id', $test)->update(['is_test' => 1]);
        $this->range($test);
        $this->range($this->samar);
        $admin = User::factory()->administrator()->create(['office_id' => null]);
        $this->issue($admin, ['office_id' => $test]);
        $this->issue($admin, ['office_id' => $this->samar]);

        $this->assertCount(1, $this->actingAs($admin)->get('/or')->viewData('page')['props']['receipts']['data']);
        $this->assertCount(1, $this->actingAs($admin)->get('/or?office_id='.$test)->viewData('page')['props']['receipts']['data']);
    }

    public function test_an_alternate_cashier_issues_but_cannot_be_named_as_the_collecting_officer(): void
    {
        $this->range($this->leyte);
        DB::table('signatories')->insert([
            ['signat_name' => 'REY UY', 'designation' => 'Cashier', 'is_bonded' => 1, 'office_id' => $this->leyte],
            ['signat_name' => 'ALT PEREZ', 'designation' => 'Clerk', 'is_bonded' => 1, 'office_id' => $this->leyte],
        ]);
        $alt = User::factory()->create(['role' => UserRole::AlternateCashier, 'office_id' => $this->leyte, 'name' => 'Alt Perez']);

        $this->issue($alt, ['col_off' => 'ALT PEREZ'])->assertSessionHasErrors('col_off');
        $this->assertSame(0, OrHeader::withoutGlobalScopes()->count());

        $this->issue($alt, ['col_off' => 'rey uy'])->assertSessionHasNoErrors();
        $or = OrHeader::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($alt->username, $or->created_by);

        $form = $this->actingAs($alt)->get('/or/create')->viewData('page')['props']['issue'];
        $this->assertSame(['REY UY'], $form['signatories']);
    }

    public function test_an_or_range_another_office_already_holds_is_refused_naming_that_office(): void
    {
        $this->range($this->samar, '0001');
        $admin = User::factory()->administrator()->create(['office_id' => $this->leyte]);

        $this->actingAs($admin)->post('/maintenance/or-ranges', ['range_start' => '0050', 'range_end' => '0120'])
            ->assertSessionHasErrors('range_start');
        $this->assertStringContainsString('Samar', session('errors')->first('range_start'));
        $this->assertSame(0, DB::table('or_number_ranges')->where('office_id', $this->leyte)->count());

        $this->actingAs($admin)->post('/maintenance/or-ranges', ['range_start' => '0200', 'range_end' => '0300'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/maintenance/or-ranges', ['range_start' => '0250', 'range_end' => '0260'])
            ->assertSessionHasErrors('range_start');
        $this->assertStringContainsString('your own range', session('errors')->first('range_start'));
    }

    public function test_signatories_sync_from_imis_only_for_the_signed_in_offices(): void
    {
        DB::table('offices')->where('id', $this->leyte)->update(['imis_code' => 'LFO']);
        config(['services.imis.api_url' => 'http://imis.test/api/v1/urrs', 'services.imis.api_token' => 'tok']);
        Http::fake(['imis.test/*' => Http::response(['data' => [['id' => 5, 'name' => 'Ana Cruz', 'position' => 'Cashier II', 'is_head' => false], ['id' => 9, 'name' => 'Rey Uy', 'position' => 'Director II', 'is_head' => true, 'head_capacity' => 'OIC']]])]);
        $admin = User::factory()->administrator()->create(['office_id' => $this->leyte]);

        $this->actingAs($admin)->post('/maintenance/signatories/sync')->assertSessionHas('status');
        $this->actingAs($admin)->post('/maintenance/signatories/sync')->assertSessionHas('status');

        $rows = DB::table('signatories')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('Director II (OIC)', $rows->firstWhere('signat_name', 'REY UY')->designation);
        $this->assertSame([1], $rows->pluck('is_head')->map(fn ($v) => (int) $v)->filter()->values()->all());
        $this->assertSame('ANA CRUZ', $rows[0]->signat_name);
        $this->assertSame($this->leyte, $rows[0]->office_id);
        $this->assertSame(0, (int) $rows[0]->is_bonded);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'office_code=LFO'));
    }

    public function test_a_report_prints_the_signatories_picked_for_it_else_the_office_defaults(): void
    {
        DB::table('signatories')->insert([
            ['signat_name' => 'ANA CRUZ', 'designation' => 'Cashier', 'is_bonded' => 1, 'office_id' => $this->leyte],
            ['signat_name' => 'BEN REYES', 'designation' => 'Chief', 'is_bonded' => 1, 'office_id' => $this->leyte],
        ]);
        DB::table('settings')->insert(['setting_key' => "signatory_prepared_by@{$this->leyte}", 'setting_value' => 'ANA CRUZ', 'updated_by' => 'T']);
        $admin = User::factory()->administrator()->create(['office_id' => $this->leyte]);

        $signers = fn (string $q) => $this->actingAs($admin)->get('/reports/summary'.$q)->viewData('page')['props']['reportSigners'];

        $this->assertSame('ANA CRUZ', $signers('')['selected']['prepared_by']);
        $this->assertSame('BEN REYES', $signers('?prepared_by=BEN+REYES')['selected']['prepared_by']);
        $this->assertSame('ANA CRUZ', $signers('?prepared_by=SOMEONE+ELSE')['selected']['prepared_by']);
        $this->assertCount(2, $signers('')['options']);

        // Approved by is the office head whenever IMIS names one, whatever is asked for.
        DB::table('signatories')->where('signat_name', 'BEN REYES')->update(['is_head' => 1]);
        $this->assertSame('BEN REYES', $signers('?approved_by=ANA+CRUZ')['approved']['name']);
        $this->assertSame('Chief', $signers('')['approved']['designation']);
    }

    public function test_every_pdf_prints_a_parenthetical_title_on_its_own_line_without_failing(): void
    {
        DB::table('signatories')->insert(['signat_name' => 'ANA CRUZ', 'designation' => 'Senior Personnel Specialist (Senior Human Resource Specialist)', 'is_bonded' => 1, 'is_head' => 1, 'office_id' => $this->leyte]);
        DB::table('settings')->insert(['setting_key' => "signatory_prepared_by@{$this->leyte}", 'setting_value' => 'ANA CRUZ', 'updated_by' => 'T']);
        $this->range($this->leyte);
        $admin = User::factory()->administrator()->create(['office_id' => $this->leyte]);
        $this->issue($admin);
        $period = '?date_from=2026-01-01&date_to=2026-12-31&from=2026-01-01&to=2026-12-31&date='.now()->toDateString();

        $codes = [];
        foreach (['/reports/summary/pdf', '/reports/collection/pdf', '/reports/fund-remittance/pdf', '/reports/dcar/pdf', '/reports/cashbook/pdf', '/reports/raaf/pdf', '/deposits/pdf'] as $url) {
            $codes[$url] = $this->actingAs($admin)->get($url.$period)->getStatusCode();
        }
        $this->assertLessThan(400, max($codes));
    }

    public function test_a_collecting_officer_reaches_import_and_export_but_not_backup(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CollectingOfficer, 'office_id' => $this->leyte]);

        foreach (['/sync', '/maintenance/legacy-export', '/maintenance/legacy-import'] as $url) {
            $this->actingAs($officer)->get($url)->assertOk();
        }
        $this->actingAs($officer)->get('/backup')->assertForbidden();
    }

    public function test_the_signed_in_position_hides_its_parenthetical_title(): void
    {
        $user = User::factory()->create(['position' => 'Personnel Specialist I (Human Resource Specialist I)']);

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.user.position', 'Personnel Specialist I'));
    }

    public function test_the_default_signatories_are_kept_per_office(): void
    {
        foreach ([[User::factory()->administrator()->create(['office_id' => $this->leyte]), $this->leyte, 'ANA CHIEF'], [User::factory()->administrator()->create(['office_id' => $this->samar]), $this->samar, 'BEN CHIEF']] as [$user, $office, $name]) {
            DB::table('signatories')->insert(['signat_name' => $name, 'designation' => 'Chief', 'office_id' => $office]);
            $this->actingAs($user)->post('/maintenance/signatories/defaults', ['prepared_by' => $name, 'approved_by' => $name])->assertSessionHasNoErrors();
        }

        $this->assertSame('ANA CHIEF', DB::table('settings')->where('setting_key', "signatory_approved_by@{$this->leyte}")->value('setting_value'));
        $this->assertSame('BEN CHIEF', DB::table('settings')->where('setting_key', "signatory_approved_by@{$this->samar}")->value('setting_value'));
    }

    public function test_an_administrator_is_not_held_to_an_office_but_numbers_from_their_own(): void
    {
        $this->range($this->leyte);
        $this->range($this->samar);
        $this->issue($this->ana);
        $this->issue($this->ben);
        $admin = User::factory()->administrator()->create(['office_id' => $this->samar]);
        $leyteReceipt = OrHeader::withoutGlobalScopes()->where('office_id', $this->leyte)->sole();

        $this->actingAs($admin)->get('/or')->assertInertia(fn ($p) => $p->where('receipts.total', 2));
        $this->actingAs($admin)->get("/or/{$leyteReceipt->id}")->assertOk();

        $this->issue($admin)->assertSessionHas('status');
        $mine = OrHeader::withoutGlobalScopes()->where('office_id', $this->samar)->orderBy('id')->pluck('or_no')->all();
        $this->assertSame(['0001', '0002'], $mine);
        $this->assertSame(1, OrHeader::withoutGlobalScopes()->where('office_id', $this->leyte)->count());
    }

    public function test_an_administrator_without_an_office_is_not_blocked_and_gets_every_fund(): void
    {
        $ctx = OfficeFunds::forUser(User::factory()->administrator()->create(['office_id' => null]));

        $this->assertNull($ctx['blocked']);
        $this->assertFalse($ctx['restricted']);
    }
}
