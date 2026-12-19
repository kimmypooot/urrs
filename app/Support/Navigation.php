<?php

namespace App\Support;

use App\Enums\Permission as P;
use App\Models\User;

/**
 * The sidebar, as the legacy config/navigation.php laid it out. One registry
 * feeds the sidebar, the dashboard cards and the placeholder routes, and every
 * entry is open only to the permission it names. Pages not yet ported render a
 * placeholder (PlaceholderController); give one a real route to replace it.
 */
class Navigation
{
    /**
     * A `caption` among a group's items is a plain label over the ones that follow it.
     *
     * @return list<array{group: string, icon: string, items: list<array{key: string, label: string, path: string, icon: string, permission: P}|array{caption: string}>}>
     */
    private static function groups(): array
    {
        $item = fn (string $key, string $label, string $path, string $icon, P $permission) => compact('key', 'label', 'path', 'icon', 'permission');

        return [
            ['group' => 'Official Receipts', 'icon' => 'documentText', 'items' => [
                $item('or', 'Official Receipts', '/or', 'documentText', P::OrIssue),
            ]],
            ['group' => 'Reports', 'icon' => 'chartBar', 'items' => [
                ['caption' => 'Daily'],
                $item('reports.daily', 'Daily Collection', '/reports/daily', 'calendar', P::ReportDaily),
                $item('reports.dcar', 'Accountability (DCAR)', '/reports/dcar', 'clipboard', P::ReportDcar),
                ['caption' => 'For a period'],
                $item('deposits', 'Collections & Deposits', '/deposits', 'building', P::Deposits),
                $item('reports.collection', 'Detailed Collection', '/reports/collection', 'list', P::ReportDetailed),
                $item('reports.summary', 'Summary Collection', '/reports/summary', 'grid', P::ReportSummary),
                $item('reports.cashbook', 'Official Cash Book', '/reports/cashbook', 'bookOpen', P::ReportAnalysis),
                $item('reports.fund-remittance', 'Fund Remittance', '/reports/fund-remittance', 'arrowRight', P::ReportFundRemittance),
                $item('reports.raaf', 'Accountable Forms', '/reports/raaf', 'clipboardCheck', P::ReportRaaf),
                ['caption' => 'Analysis'],
                $item('reports.analysis', 'Collection Analysis', '/reports/collection-analysis', 'activity', P::ReportAnalysis),
            ]],
            ['group' => 'Maintenance', 'icon' => 'cog', 'items' => [
                $item('maintenance.funds', 'Funds', '/maintenance/funds', 'database', P::Funds),
                $item('maintenance.codes', 'Account Codes', '/maintenance/codes', 'tag', P::AccountCodes),
                $item('maintenance.classifications', 'Collection Classifications', '/maintenance/classifications', 'list', P::Classifications),
                $item('maintenance.fees', 'Preset Fees', '/maintenance/fees', 'documentText', P::PresetFees),
                $item('maintenance.signatories', 'Signatories', '/maintenance/signatories', 'pencil', P::Signatories),
                $item('maintenance.or-ranges', 'OR Number Ranges', '/maintenance/or-ranges', 'sort', P::OrRanges),
            ]],
            ['group' => 'Import & Export', 'icon' => 'download', 'items' => [
                $item('sync', 'Data Sync', '/sync', 'refresh', P::DataSync),
                $item('maintenance.data', 'Transfer Codes & Fees', '/maintenance/data', 'arrowRight', P::Backup),
                $item('legacy.export', 'Legacy System Export', '/maintenance/legacy-export', 'download', P::LegacyExport),
                $item('legacy.import', 'Legacy Data Import', '/maintenance/legacy-import', 'upload', P::LegacyImport),
            ]],
            ['group' => 'Administration', 'icon' => 'shield', 'items' => [
                $item('office', 'Office Management', '/office', 'building', P::Offices),
                $item('officers', 'Collecting Officers', '/officers', 'users', P::Officers),
                $item('settings', 'System Settings', '/settings', 'cog', P::Settings),
                $item('backup', 'Backup & Restore', '/backup', 'archive', P::Backup),
                $item('audit', 'Audit Log', '/audit', 'eye', P::AuditLog),
            ]],
            ['group' => 'Documentation', 'icon' => 'bookOpen', 'items' => [
                $item('docs.manual', "User's Manual", '/docs/manual', 'bookOpen', P::DocManual),
                $item('docs.whats-new', "What's New", '/docs/whats-new', 'megaphone', P::DocWhatsNew),
            ]],
        ];
    }

    /** What each report is for, shown on the Reports page. */
    private const REPORT_NOTES = [
        'reports.daily' => 'All receipts issued on a specific date, grouped with totals.',
        'reports.dcar' => "Daily Collection Accountability Report: counts the day's cash, checks, money orders and EFTs against the receipts, and flags BALANCED, OVER or SHORT.",
        'deposits' => "Record the deposits and remarks of each day's collections per fund, and print the Summary Report on Collections and Deposits.",
        'reports.collection' => 'All receipts with amounts broken down per fund column.',
        'reports.summary' => 'Summary of collections across all funds for a year or a chosen period.',
        'reports.cashbook' => 'The formal cash book per fund, formatted for printing.',
        'reports.fund-remittance' => 'Report of Trust and Training Fund Remittance: exam-related and non-exam collections per period.',
        'reports.raaf' => 'Report of Accountability for Accountable Forms: booklets, collections and deposits.',
        'reports.analysis' => 'Collections by service or account description over a date range, with totals.',
    ];

    /**
     * The reports the person may open, for the Reports page.
     *
     * @return list<array{label: string, href: string, icon: string, description: string}>
     */
    public static function reportsFor(User $user): array
    {
        $out = [];

        foreach (self::groups() as $group) {
            if ($group['group'] !== 'Reports') {
                continue;
            }
            foreach ($group['items'] as $item) {
                if (isset($item['permission']) && $user->role->can($item['permission'])) {
                    $out[] = ['label' => $item['label'], 'href' => $item['path'], 'icon' => $item['icon'], 'description' => self::REPORT_NOTES[$item['key']] ?? ''];
                }
            }
        }

        return $out;
    }

    /**
     * The groups the person may open, in the shape SidebarNav takes.
     *
     * @return list<array<string, mixed>>
     */
    public static function for(User $user): array
    {
        $nav = [['label' => 'Dashboard', 'href' => '/dashboard', 'icon' => 'home']];

        foreach (self::groups() as $group) {
            $items = [];
            $caption = null;

            foreach ($group['items'] as $item) {
                if (isset($item['caption'])) {
                    $caption = $item;
                } elseif ($user->role->can($item['permission'])) {
                    // A caption goes in only with the first entry the person may open under it.
                    if ($caption !== null) {
                        $items[] = $caption;
                        $caption = null;
                    }
                    $items[] = ['label' => $item['label'], 'href' => $item['path'], 'icon' => $item['icon']];
                }
            }

            if (count($items) === 1 && $group['group'] === $items[0]['label']) {
                $nav[] = $items[0];
            } elseif ($items !== []) {
                $nav[] = ['group' => $group['group'], 'icon' => $group['icon'], 'items' => $items];
            }
        }

        return $nav;
    }
}
