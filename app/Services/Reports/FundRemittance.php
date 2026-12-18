<?php

namespace App\Services\Reports;

use App\Support\FundRemittanceRows;
use App\Support\OfficeScope;
use Illuminate\Support\Facades\DB;

/**
 * Report of Trust, Training and CFAG Fund Remittance, as the previous system
 * built it. Every figure is a sum of receipt lines that are neither deleted nor
 * cancelled, dates inclusive. The groupings are presentation only: each row
 * lands in exactly one group, so what is printed always adds up to the fund.
 */
final class FundRemittance
{
    /** CFAG's account-code prefixes, in print order; anything else is OTHER RECEIPTS. */
    private const CFAG_GROUPS = [
        '632|635' => 'INCOME FROM OPERATIONS',
        '642' => 'RENT INCOME',
        '653|654' => 'SUBSIDY',
        '661' => 'DIVIDEND INCOME',
        '662' => 'GRANTS AND DONATIONS',
        '664' => 'INTEREST INCOME',
        '678' => 'MISCELLANEOUS INCOME',
        '679' => 'FINES AND PENALTIES',
        '682' => 'GAIN/LOSS ON SALE OF DISPOSED ASSETS',
    ];

    /**
     * @return array{trust: array<string, mixed>, training: array{groups: list<array<string, mixed>>, total: float}, cfag: array{groups: list<array<string, mixed>>, total: float}}
     */
    public static function for(string $from, string $to): array
    {
        $trustTotal = self::grandTotal('02', $from, $to);

        return [
            'trust' => self::trustTree(self::byFund('02', $from, $to), $trustTotal),
            'training' => ['groups' => self::trainingGroups(self::linesByDescription('03', $from, $to)), 'total' => self::grandTotal('03', $from, $to)],
            'cfag' => ['groups' => self::cfagGroups(FundRemittanceRows::perCode(self::linesByDescription('04', $from, $to))), 'total' => self::grandTotal('04', $from, $to)],
        ];
    }

    /** Whether there is anything to print. */
    public static function hasData(array $report): bool
    {
        return $report['trust']['sections'] !== [] || $report['training']['groups'] !== [] || $report['cfag']['groups'] !== [];
    }

    // ── queries ───────────────────────────────────────────────────────────────

    private static function lines(string $fund, string $from, string $to)
    {
        return OfficeScope::table('or_headers as h')->join('or_items as i', 'i.header_id', '=', 'h.id')
            ->where('h.fund_no', $fund)->where('h.is_deleted', 0)->where('h.is_cancelled', 0)->whereBetween('h.or_date', [$from, $to]);
    }

    /** Trust rows: one per account code, labelled by the fee's Picker Label, else the receipts' nature. */
    private static function byFund(string $fund, string $from, string $to): array
    {
        return self::lines($fund, $from, $to)
            ->leftJoin('preset_fees as pf', fn ($j) => $j->on('pf.fund_no', '=', 'h.fund_no')->on('pf.code', '=', 'i.code'))
            ->groupBy('i.code', 'pf.shrt_desc', 'pf.amount')->orderBy('i.code')
            ->selectRaw("i.code, COALESCE(NULLIF(TRIM(pf.shrt_desc), ''), MIN(i.nature)) AS label, SUM(i.amount) AS total_amount, COALESCE(pf.amount, 0) AS rate")
            ->get()->map(fn ($r) => (array) $r)->all();
    }

    /** Training and CFAG rows: one per account code and per description typed on the receipts. */
    private static function linesByDescription(string $fund, string $from, string $to): array
    {
        return self::lines($fund, $from, $to)
            ->leftJoin('preset_fees as pf', fn ($j) => $j->on('pf.fund_no', '=', 'h.fund_no')->on('pf.code', '=', 'i.code'))
            ->leftJoin('account_codes as ac', fn ($j) => $j->on('ac.fund_no', '=', 'h.fund_no')->on('ac.code', '=', 'i.code'))
            ->groupBy('i.code', 'descr', 'pf.shrt_desc', 'pf.amount', 'ac.nature')
            ->orderBy('i.code')->orderByRaw('MIN(h.or_date)')->orderByRaw('MIN(h.or_no)')
            ->selectRaw("i.code, NULLIF(TRIM(REPLACE(i.descript, CHAR(10), ' ')), '') AS descr, NULLIF(TRIM(pf.shrt_desc), '') AS picker_label,
                COALESCE(NULLIF(TRIM(MIN(NULLIF(TRIM(i.nature), ''))), ''), NULLIF(TRIM(ac.nature), ''), i.code) AS fallback_label,
                SUM(i.amount) AS total_amount, COALESCE(pf.amount, 0) AS rate")
            ->get()->map(fn ($r) => (array) $r)->all();
    }

    private static function grandTotal(string $fund, string $from, string $to): float
    {
        return (float) self::lines($fund, $from, $to)->sum('i.amount');
    }

    // ── presentation ──────────────────────────────────────────────────────────

    /** A line as the report prints it; participants are total ÷ rate, rounded, when there is a rate. */
    private static function line(array $r): array
    {
        $total = (float) $r['total_amount'];
        $rate = (float) $r['rate'];
        $n = $rate > 0 ? (int) round($total / $rate) : 0;

        return ['label' => $r['label'], 'total' => $total, 'rate' => $rate, 'count' => $n > 0 ? $n : null];
    }

    private static function startsWith(string $code, string $prefixes): bool
    {
        foreach (explode('|', $prefixes) as $p) {
            if (str_starts_with($code, $p)) {
                return true;
            }
        }

        return false;
    }

    /** CFAG: rows bucketed by code prefix, in the declared order, the rest under OTHER RECEIPTS. */
    private static function cfagGroups(array $rows): array
    {
        $buckets = [];
        foreach ($rows as $row) {
            $label = 'OTHER RECEIPTS';
            foreach (self::CFAG_GROUPS as $prefixes => $name) {
                if (self::startsWith($row['code'], $prefixes)) {
                    $label = $name;
                    break;
                }
            }
            $buckets[$label][] = self::line($row);
        }

        $groups = [];
        foreach ([...array_values(self::CFAG_GROUPS), 'OTHER RECEIPTS'] as $label) {
            if (! empty($buckets[$label])) {
                $groups[] = ['label' => $label, 'rows' => $buckets[$label]];
            }
        }

        return $groups;
    }

    /** Training: seminar and registration fees (622, 606) apart from other income, each merged by label and rate. */
    private static function trainingGroups(array $rows): array
    {
        $seminar = array_filter($rows, fn ($r) => self::startsWith($r['code'], '622|606'));
        $other = array_filter($rows, fn ($r) => ! self::startsWith($r['code'], '622|606'));
        $line = fn (array $r) => ['label' => $r['label'], 'total' => (float) $r['total_amount'], 'rate' => (float) $r['rate'], 'count' => $r['participants']];

        $groups = [];
        if ($seminar) {
            $groups[] = ['label' => 'TRAINING/s CONDUCTED', 'rows' => array_map($line, FundRemittanceRows::consolidate(array_values($seminar)))];
        }
        if ($other) {
            $groups[] = ['label' => 'OTHER INCOME', 'rows' => array_map($line, FundRemittanceRows::consolidate(array_values($other)))];
        }

        return $groups;
    }

    /** code => category, subcategory, their orders and the subtotal band, from Account Code Maintenance. */
    private static function classification(string $fund): array
    {
        $map = [];
        $rows = DB::table('account_codes as ac')
            ->leftJoin('collection_categories as c', 'c.id', '=', 'ac.category_id')
            ->leftJoin('collection_subcategories as s', 's.id', '=', 'ac.subcategory_id')
            ->where('ac.fund_no', $fund)
            ->get(['ac.code', 'c.name as category', 'c.sort_order as cat_order', 's.name as subcategory', 's.sort_order as sub_order', 's.subtotal_group']);

        foreach ($rows as $r) {
            $band = trim((string) $r->subtotal_group);
            $map[(string) $r->code] = [
                'category' => $r->category, 'subcategory' => $r->subcategory,
                'cat_order' => (int) ($r->cat_order ?? 999), 'sub_order' => (int) ($r->sub_order ?? 999),
                // A subcategory with no band subtotals on its own.
                'band' => $band !== '' ? $band : $r->subcategory,
            ];
        }

        return $map;
    }

    /**
     * The Trust fund as sections > bands > groups > rows, read from the stored
     * classification, with a subtotal per band and a total per section. An
     * unclassified code is shown under UNCLASSIFIED, never dropped. The grand
     * total is the sum of what is printed, and is compared with the fund's own
     * total: a difference is reported, not absorbed.
     */
    private static function trustTree(array $rows, float $expected): array
    {
        $map = self::classification('02');

        if (! array_filter($map, fn ($m) => $m['category'] !== null)) {
            return self::legacyTrust($rows, $expected);   // no classification at all: the old prefix grouping
        }

        $tree = [];
        foreach ($rows as $row) {
            $cls = $map[(string) $row['code']] ?? null;
            $cat = $cls['category'] ?? null;
            $sub = $cls['subcategory'] ?? null;
            $catLabel = $cat ?? 'UNCLASSIFIED';
            $bandLabel = ($cls['band'] ?? null) ?? ($sub ?? $catLabel);
            $grpLabel = $sub ?? $catLabel;
            $catOrder = $cat === null ? 9999 : $cls['cat_order'];
            $subOrder = $cat === null ? 9999 : $cls['sub_order'];

            $tree[$catLabel]['order'] ??= $catOrder;
            $band = &$tree[$catLabel]['bands'][$bandLabel];
            $band['order'] = min($band['order'] ?? $subOrder, $subOrder);   // a band sorts where its first subcategory sits
            $band['groups'][$grpLabel]['order'] ??= $subOrder;
            $band['groups'][$grpLabel]['rows'][] = self::line($row);
            unset($band);
        }

        uasort($tree, fn ($a, $b) => $a['order'] <=> $b['order']);

        $sections = [];
        $grand = 0.0;
        foreach ($tree as $catLabel => $cat) {
            uasort($cat['bands'], fn ($a, $b) => $a['order'] <=> $b['order']);
            $bands = [];
            $sectionSum = 0.0;

            foreach ($cat['bands'] as $bandLabel => $band) {
                uasort($band['groups'], fn ($a, $b) => $a['order'] <=> $b['order']);
                $groups = [];
                $sum = 0.0;
                foreach ($band['groups'] as $grpLabel => $grp) {
                    foreach ($grp['rows'] as $r) {
                        $sum += $r['total'];
                    }
                    $groups[] = ['label' => $grpLabel, 'rows' => $grp['rows']];
                }
                // A band whose only group has its own name would print that heading twice.
                $bands[] = ['label' => $bandLabel, 'groups' => $groups, 'subtotal' => $sum, 'suppress_heading' => count($groups) === 1 && $groups[0]['label'] === $bandLabel];
                $sectionSum += $sum;
            }

            // A section of one band already shows its figure as that band's subtotal.
            $sections[] = ['label' => $catLabel, 'bands' => $bands, 'total' => $sectionSum, 'suppress_total' => count($bands) === 1];
            $grand += $sectionSum;
        }

        return self::tree($sections, $grand, $expected);
    }

    private static function tree(array $sections, float $grand, float $expected): array
    {
        $variance = round($grand - $expected, 2);

        return ['sections' => $sections, 'grand' => $grand, 'expected' => $expected, 'variance' => $variance, 'reconciled' => abs($variance) < 0.005];
    }

    /** Before the classification existed: the Trust fund grouped by code prefix, one band per group. */
    private static function legacyTrust(array $rows, float $expected): array
    {
        $exact = fn (string $code, array $codes) => in_array($code, $codes, true);
        $groups = [];
        foreach ($rows as $row) {
            $c = (string) $row['code'];
            $label = match (true) {
                $exact($c, ['614-01', '614-02']) => 'PPT',
                $exact($c, ['614-03', '614-04']) => 'COMEX',
                str_starts_with($c, '614-12') => 'SPECIAL ELIGIBILITIES',
                str_starts_with($c, '614') => 'OTHER EXAMS:',
                self::startsWith($c, '628|664|679|682|678') => 'NON-EXAM RELATED COLLECTIONS',
                default => 'Others',
            };
            $groups[$label][] = $row;
        }
        if (isset($groups['SPECIAL ELIGIBILITIES'])) {
            usort($groups['SPECIAL ELIGIBILITIES'], fn ($a, $b) => strnatcasecmp($a['code'], $b['code']));
        }

        $bands = [];
        $grand = 0.0;
        foreach (['PPT', 'COMEX', 'OTHER EXAMS:', 'SPECIAL ELIGIBILITIES', 'Others', 'NON-EXAM RELATED COLLECTIONS'] as $label) {
            if (empty($groups[$label])) {
                continue;
            }
            $lines = array_map(self::line(...), $groups[$label]);
            $sum = array_sum(array_column($lines, 'total'));
            $bands[] = ['label' => $label, 'groups' => [['label' => $label, 'rows' => $lines]], 'subtotal' => $sum, 'suppress_heading' => true];
            $grand += $sum;
        }

        return self::tree($bands ? [['label' => 'TRUST FUND COLLECTIONS', 'bands' => $bands, 'total' => $grand, 'suppress_total' => false]] : [], $grand, $expected);
    }
}
