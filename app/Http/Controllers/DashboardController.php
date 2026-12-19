<?php

namespace App\Http\Controllers;

use App\Enums\Permission as P;
use App\Enums\UserRole;
use App\Services\DashboardFigures;
use App\Services\DashboardNotices;
use App\Support\Navigation;
use App\Support\OfficeScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The landing page, put together from the person's permissions: what a role may
 * not open is neither linked nor queried. The cards come with the page; the
 * panels under them follow, and one that fails does not take the page with it.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $role = $request->user()->role;
        $today = now()->toDateString();
        $figures = DashboardFigures::for($today, $role->can(P::Deposits));
        $actions = $this->actions($role);

        return Inertia::render('Dashboard', [
            'office' => OfficeScope::name(),
            'figures' => $figures,
            'panels' => Inertia::defer(fn () => DashboardFigures::panels($today, $role->can(P::OrIssue)), rescue: true),
            'notices' => DashboardNotices::for($role, $figures['deposits']),
            'primaryAction' => $actions[0] ?? null,
            'actions' => $actions,
            'links' => [
                'daily' => $role->can(P::ReportDaily) ? "/reports/daily?date={$today}" : null,
                'receipts' => $role->can(P::OrIssue) ? '/or' : null,
                'analysis' => $role->can(P::ReportAnalysis) ? '/reports/collection-analysis' : null,
            ],
            'administration' => $role->can(P::Officers) ? DashboardFigures::administration() : null,
            'modules' => collect(Navigation::for($request->user()))->filter(fn (array $entry) => isset($entry['items']))
                ->map(fn (array $entry) => ['items' => array_values(array_filter($entry['items'], fn (array $item) => isset($item['href'])))] + $entry)->values()->all(),
        ]);
    }

    /**
     * The shortcuts the role may use, the most likely first: that one is also the banner's button.
     *
     * @return list<array{label:string,href:string,icon:string}>
     */
    private function actions(UserRole $role): array
    {
        return collect([
            ['Issue Official Receipt', '/or/create', 'plus', P::OrIssue],
            ['View Issued Receipts', '/or', 'documentText', P::OrIssue],
            ['Collection Analysis', '/reports/collection-analysis', 'activity', P::ReportAnalysis],
            ['Daily Collection', '/reports/daily', 'calendar', P::ReportDaily],
            ['Accountability (DCAR)', '/reports/dcar', 'clipboard', P::ReportDcar],
            ['Summary Collection', '/reports/summary', 'grid', P::ReportSummary],
            ['Detailed Collection', '/reports/collection', 'list', P::ReportDetailed],
            ['Official Cash Book', '/reports/cashbook', 'bookOpen', P::ReportAnalysis],
        ])->filter(fn (array $a) => $role->can($a[3]))
            ->map(fn (array $a) => ['label' => $a[0], 'href' => $a[1], 'icon' => $a[2]])->values()->all();
    }
}
