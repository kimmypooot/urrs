<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\OrHeader;
use App\Models\OrItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_sign_in_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_an_administrator_sees_every_group_and_a_collecting_officer_only_theirs(): void
    {
        $admin = User::factory()->administrator()->create();
        $officer = User::factory()->create();

        $groups = fn (User $user) => collect($this->actingAs($user)->get('/dashboard')->viewData('page')['props']['navigation'])
            ->pluck('group')->filter()->values()->all();

        $this->assertSame(['Reports', 'Maintenance', 'Import & Export', 'Administration', 'Documentation'], $groups($admin));
        $this->assertSame(['Reports', 'Maintenance', 'Import & Export', 'Documentation'], $groups($officer));
        $this->assertTrue(collect($this->actingAs($officer)->get('/dashboard')->viewData('page')['props']['navigation'])->contains('label', 'Official Receipts'));
    }

    public function test_a_page_is_open_only_to_the_permission_it_names(): void
    {
        $officer = User::factory()->create(['role' => UserRole::AlternateCashier]);

        $this->actingAs($officer)->get('/docs/manual')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Docs/Show'));
        $this->actingAs($officer)->get('/maintenance/funds')->assertForbidden();
        $this->actingAs($officer)->get('/maintenance/legacy-import')->assertForbidden();

        $this->actingAs(User::factory()->administrator()->create())->get('/maintenance/legacy-import')->assertOk();
    }

    public function test_the_collecting_officer_holds_a_subset_of_the_administrator(): void
    {
        foreach (UserRole::CollectingOfficer->permissions() as $permission) {
            $this->assertTrue(UserRole::Administrator->can($permission));
        }
        $this->assertSame(Permission::cases(), UserRole::Administrator->permissions());
    }

    /** A receipt in the books: its lines carry the cancelled flag with it, as cancelling one does. */
    private function receipt(string $orNo, string $date, float $amount, array $over = []): void
    {
        $fund = $over['fund_no'] ?? '01';
        Fund::where('fund_no', $fund)->existsOr(fn () => Fund::forceCreate(['fund_no' => $fund, 'fund_desc' => "FUND {$fund}", 'fund_acct' => 'A']));
        $or = OrHeader::forceCreate($over + [
            'office_id' => self::homeOffice(),
            'or_no' => $orNo, 'or_date' => $date, 'or_date_original' => $date, 'payor' => "PAYOR {$orNo}", 'fund_no' => $fund, 'fund_desc' => "FUND {$fund}",
            'total' => $amount, 'trans_type' => 1, 'col_off' => 'X', 'created_by' => 'T',
        ]);
        OrItem::create(['office_id' => self::homeOffice(), 'header_id' => $or->id, 'or_no' => $orNo, 'or_date' => $date, 'fund_no' => $fund, 'fund_desc' => "FUND {$fund}", 'code' => '100', 'nature' => 'FEE', 'amount' => $amount, 'is_cancelled' => $over['is_cancelled'] ?? 0]);
    }

    private function deposit(string $collected, float $amount, array $over = []): void
    {
        DB::table('deposit_modes')->insertOrIgnore(['code' => 'CASH', 'label' => 'Cash']);
        DB::table('collection_deposits')->insert($over + ['office_id' => self::homeOffice(), 'collection_date' => $collected, 'fund_no' => '01', 'deposit_date' => $collected, 'mode_code' => 'CASH', 'amount' => $amount, 'created_by' => 'T']);
    }

    private function office(string $name, array $over = []): int
    {
        return DB::table('offices')->insertGetId($over + ['office_name' => $name, 'imis_code' => $name, 'office_address' => 'A', 'contact_details' => 'N/A']);
    }

    /** The page's props with the panels that follow it. */
    private function dashboard(User $user, array $session = []): array
    {
        $props = [];
        $this->actingAs($user)->withSession($session)->get('/dashboard')->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $props = $page->toArray()['props'];
                $this->assertArrayNotHasKey('panels', $props);
                $page->loadDeferredProps(function (Assert $later) use (&$props) {
                    $props['panels'] = $later->toArray()['props']['panels'];
                });
            });

        return $props;
    }

    public function test_the_figures_cover_today_and_the_reporting_period_without_cancelled_or_deleted_receipts(): void
    {
        $this->travelTo('2026-07-10 09:00:00');
        $office = $this->office('Leyte');
        $mine = ['office_id' => $office];
        $this->receipt('0001', '2026-06-20', 999, $mine); // the period before
        $this->receipt('0002', '2026-06-21', 100.25, $mine);
        $this->receipt('0003', '2026-07-10', 50.50, $mine);
        $this->receipt('0004', '2026-07-10', 149.25, $mine + ['fund_no' => '02', 'trans_type' => 2]);
        $this->receipt('0005', '2026-07-10', 700, $mine + ['is_cancelled' => 1]);
        $this->receipt('0006', '2026-07-10', 800, $mine + ['is_deleted' => 1]);

        $props = $this->dashboard(User::factory()->create(['office_id' => $office]));

        $this->assertSame('Leyte', $props['office']);
        $this->assertEquals(['date' => '2026-07-10', 'total' => 199.75, 'receipts' => 2, 'cancelled' => 1, 'average' => 99.88], $props['figures']['today']);
        $this->assertEquals(['from' => '2026-06-21', 'to' => '2026-07-20', 'total' => 300, 'receipts' => 3, 'cancelled' => 1, 'average' => 100], $props['figures']['period']);

        $panels = $props['panels'];
        $this->assertSame('day', $panels['grain']);
        $this->assertEquals([['2026-06-21', 1, 100.25], ['2026-07-10', 2, 199.75]], array_map(fn ($t) => [$t['bucket'], $t['receipts'], $t['amount']], $panels['trend']));
        $this->assertEquals([['01 — FUND 01', 2, 150.75, 50.2], ['02 — FUND 02', 1, 149.25, 49.8]], array_map(fn ($f) => [$f['name'], $f['receipts'], $f['amount'], $f['share']], $panels['funds']));
        $this->assertEquals([['Cash', 150.75], ['Check', 149.25]], array_map(fn ($m) => [$m['name'], $m['amount']], $panels['modes']));
        $this->assertSame(['0005', '0004', '0003', '0002', '0001'], array_column($panels['recent'], 'or_no'));
        $this->assertTrue($panels['recent'][0]['cancelled']);
    }

    public function test_deposits_are_set_against_the_periods_collections_and_a_difference_is_noticed(): void
    {
        $this->travelTo('2026-07-10 09:00:00');
        $office = $this->office('Leyte');
        $officer = User::factory()->create(['office_id' => $office]);
        $this->receipt('0001', '2026-07-01', 500, ['office_id' => $office]);
        $this->deposit('2026-07-01', 300, ['office_id' => $office]);
        $this->deposit('2026-07-01', 90, ['office_id' => $office, 'is_deleted' => 1]);
        $this->deposit('2026-06-01', 90, ['office_id' => $office]);

        $props = $this->dashboard($officer);
        $this->assertEquals(['total' => 300, 'collected' => 500, 'variance' => -200, 'status' => 'under'], $props['figures']['deposits']);
        $notice = collect($props['notices'])->firstWhere('href', '/deposits');
        $this->assertSame(['warning', 'Attention', 'Under-deposit of ₱200.00 this period'], [$notice['level'], $notice['tag'], $notice['title']]);

        $this->deposit('2026-07-01', 200, ['office_id' => $office]);
        $props = $this->dashboard($officer);
        $this->assertSame('balanced', $props['figures']['deposits']['status']);
        $this->assertNull(collect($props['notices'])->firstWhere('href', '/deposits'));
    }

    public function test_each_office_sees_its_own_figures_and_the_office_picker_narrows_them(): void
    {
        $this->travelTo('2026-07-10 09:00:00');
        $leyte = $this->office('Leyte');
        $samar = $this->office('Samar');
        $test = $this->office('Trial', ['is_test' => 1]);
        foreach ([[$leyte, 100], [$samar, 20], [$test, 3]] as [$office, $amount]) {
            $this->receipt('0001', '2026-07-10', $amount, ['office_id' => $office]);
            $this->deposit('2026-07-10', $amount, ['office_id' => $office]);
        }
        $seen = fn (array $p) => [$p['figures']['today']['total'], $p['figures']['period']['total'], $p['figures']['deposits']['total'], array_sum(array_column($p['panels']['trend'], 'amount')), array_sum(array_column($p['panels']['funds'], 'amount')), count($p['panels']['recent'])];
        $admin = User::factory()->administrator()->create(['office_id' => $leyte]);

        $this->assertEquals([20, 20, 20, 20, 20, 1], $seen($this->dashboard(User::factory()->create(['office_id' => $samar]))));
        $this->assertEquals([120, 120, 120, 120, 120, 2], $seen($this->dashboard($admin)));
        $this->assertEquals([100, 100, 100, 100, 100, 1], $seen($this->dashboard($admin, ['office_view' => $leyte])));
    }

    public function test_a_role_is_sent_only_what_it_may_open(): void
    {
        $this->travelTo('2026-07-10 09:00:00');
        $this->receipt('0001', '2026-07-10', 100);

        $viewer = $this->dashboard(User::factory()->create(['role' => UserRole::RegionalViewer, 'office_id' => null]));
        $this->assertNull($viewer['figures']['deposits']);
        $this->assertNull($viewer['panels']['recent']);
        $this->assertNull($viewer['links']['receipts']);
        $this->assertNull($viewer['administration']);
        $this->assertSame([], $viewer['notices']);
        $this->assertSame('/reports/collection-analysis', $viewer['primaryAction']['href']);

        $officer = $this->dashboard(User::factory()->create());
        $this->assertSame('/or/create', $officer['primaryAction']['href']);
        $this->assertSame('/reports/daily?date=2026-07-10', $officer['links']['daily']);
        $this->assertNull($officer['administration']);

        $this->office('Leyte');
        $this->office('Trial', ['is_test' => 1]);
        $admin = $this->dashboard(User::factory()->administrator()->create());
        $this->assertEquals(['accounts' => User::count(), 'offices' => DB::table('offices')->where('is_test', 0)->count(), 'funds' => Fund::count(), 'account_codes' => DB::table('account_codes')->count()], $admin['administration']);
    }

    public function test_every_link_the_dashboard_offers_opens(): void
    {
        foreach ([User::factory()->administrator()->create(), User::factory()->create(), User::factory()->create(['role' => UserRole::RegionalViewer, 'office_id' => null])] as $user) {
            $props = $this->dashboard($user);
            $hrefs = [...array_column($props['actions'], 'href'), ...array_filter($props['links']), ...array_filter(array_column($props['notices'], 'href'))];
            foreach (array_unique($hrefs) as $href) {
                $this->assertContains($this->get($href)->getStatusCode(), [200, 302], $href);
            }
        }
    }
}
