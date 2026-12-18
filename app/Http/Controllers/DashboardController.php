<?php

namespace App\Http\Controllers;

use App\Enums\Permission as P;
use App\Services\Backup\Backups;
use App\Services\DashboardFigures;
use App\Services\OrInventory;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The landing page: today's figures, quick actions, and a card for each group the role may open. */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $role = $request->user()->role;

        $actions = collect([
            ['New receipt', '/or/create', 'plus', P::OrIssue],
            ['Receipts', '/or', 'documentText', P::OrIssue],
            ['Daily', '/reports/daily', 'calendar', P::ReportDaily],
            ['DCAR', '/reports/dcar', 'clipboard', P::ReportDcar],
            ['Cash book', '/reports/cashbook', 'bookOpen', P::ReportAnalysis],
        ])->filter(fn ($a) => $role->can($a[3]))->map(fn ($a) => ['label' => $a[0], 'href' => $a[1], 'icon' => $a[2]])->values();

        return Inertia::render('Dashboard', [
            'cards' => array_values(array_filter(Navigation::for($request->user()), fn (array $entry) => isset($entry['items']))),
            'actions' => $actions,
            'figures' => DashboardFigures::for(now()->toDateString()),
            'canOpenReceipts' => $role->can(P::OrIssue),
            // The numbers-running-low notice is for those who issue receipts or set up ranges.
            'backupAlerts' => $role->can(P::Backup) ? Backups::dashboardAlerts() : [],
            'orNotice' => $role->can(P::OrIssue) || $role->can(P::OrRanges) ? OrInventory::message(OrInventory::snapshot()) : null,
        ]);
    }
}
