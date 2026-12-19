<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_person_sees_only_the_reports_their_role_allows(): void
    {
        $labels = fn (User $u) => collect($this->actingAs($u)->get('/reports')->assertOk()->viewData('page')['props']['reports'])->pluck('label')->all();

        $admin = $labels(User::factory()->administrator()->create());
        $officer = $labels(User::factory()->create());

        $this->assertCount(9, $admin);
        $this->assertContains('Collections & Deposits', $admin);
        $this->assertContains('Collections & Deposits', $officer);
        $this->assertCount(9, $officer);
        $this->assertContains('Daily Collection', $officer);
    }

    public function test_every_card_has_a_description_and_a_link(): void
    {
        $this->actingAs(User::factory()->administrator()->create())->get('/reports')
            ->assertInertia(fn (Assert $page) => $page->component('Reports/Index')->has('reports', 9, fn (Assert $r) => $r->where('description', fn ($d) => $d !== '')->where('href', fn ($h) => str_starts_with($h, '/'))->etc()));
    }

    /** The Reports group of the sidebar, a caption shown as "# Daily". */
    private function sidebar(User $user): array
    {
        $items = collect($this->actingAs($user)->get('/reports')->viewData('page')['props']['navigation'])->firstWhere('group', 'Reports')['items'];

        return array_map(fn (array $i) => isset($i['caption']) ? '# '.$i['caption'] : $i['label'].' '.$i['href'], $items);
    }

    public function test_the_sidebar_sorts_the_reports_into_daily_for_a_period_and_analysis(): void
    {
        $all = [
            '# Daily', 'Daily Collection /reports/daily', 'Accountability (DCAR) /reports/dcar',
            '# For a period', 'Collections & Deposits /deposits', 'Detailed Collection /reports/collection', 'Summary Collection /reports/summary',
            'Official Cash Book /reports/cashbook', 'Fund Remittance /reports/fund-remittance', 'Accountable Forms /reports/raaf',
            '# Analysis', 'Collection Analysis /reports/collection-analysis',
        ];

        $this->assertSame($all, $this->sidebar(User::factory()->administrator()->create()));
        $this->assertSame($all, $this->sidebar(User::factory()->create()));
        $this->assertSame($all, $this->sidebar(User::factory()->create(['role' => UserRole::AlternateCashier])));
    }

    public function test_a_regional_viewer_is_not_shown_deposits_and_still_cannot_open_them(): void
    {
        $viewer = User::factory()->create(['role' => UserRole::RegionalViewer, 'office_id' => null]);

        $sidebar = $this->sidebar($viewer);
        $this->assertNotContains('Collections & Deposits /deposits', $sidebar);
        $this->assertSame(['# For a period', 'Detailed Collection /reports/collection'], array_slice($sidebar, 3, 2));
        $this->get('/deposits')->assertForbidden();
    }

    public function test_every_report_in_the_sidebar_opens_for_whoever_is_shown_it(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = User::factory()->create(['role' => $role]);
            $links = array_filter($this->sidebar($user), fn (string $line) => ! str_starts_with($line, '#'));
            foreach ($links as $line) {
                $this->get(trim(strrchr($line, ' ')))->assertOk();
            }
        }
    }

    public function test_the_dashboards_module_list_holds_only_links(): void
    {
        $modules = $this->actingAs(User::factory()->create())->get('/dashboard')->viewData('page')['props']['modules'];
        $reports = collect($modules)->firstWhere('group', 'Reports')['items'];

        $this->assertCount(9, $reports);
        $this->assertCount(9, array_filter(array_column($reports, 'href')));
    }
}
