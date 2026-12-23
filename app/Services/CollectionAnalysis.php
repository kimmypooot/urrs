<?php

namespace App\Services;

use App\Enums\PaymentMode;
use App\Support\FinancialPeriod;
use App\Support\OfficeScope;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Collection Analysis: aggregates over receipt lines, all done in SQL, and the rules behind
 * the headline figures. Cancelled and deleted receipts count in none of them.
 *
 * COPIES: or_items has no quantity, so copies are amount / the code's preset unit fee, only when
 * that division is exact. Lines that cannot be converted (fee 0.00 or no preset) are counted as
 * `units_unknown_lines` and shown, never treated as zero or one. The CURRENT fee is used, so
 * copies of earlier receipts follow a later fee change; peso figures never do.
 */
final class CollectionAnalysis
{
    public const PAGE_SIZE = 50;

    private const UNITS = 'CASE WHEN pf.amount > 0 AND MOD(i.amount, pf.amount) = 0 THEN i.amount / pf.amount END';

    private const SERVICE_RAW = "COALESCE(NULLIF(TRIM(REPLACE(i.descript, CHAR(10), ' ')), ''), TRIM(i.nature))";

    /**
     * A trailing "(N copy)" / "(N copies)" is the size of the request, not part of the service,
     * so "(1 copy)" and "(10 copies)" group as one service. Other parentheses stay:
     * "(May 4-7, 2026)", "(LRF)". Bracket expressions only, so PCRE and MariaDB read it alike.
     */
    private const COPY_SUFFIX = '[[:space:]]*[(][[:space:]]*[0-9]+[[:space:]]*(COPY|COPIES)[.]?[[:space:]]*[)][[:space:]]*$';

    private const BASE = 'FROM or_items i
        JOIN or_headers h ON h.id = i.header_id
        LEFT JOIN preset_fees pf ON pf.fund_no = i.fund_no AND pf.code = i.code
        WHERE h.is_deleted = 0 AND h.is_cancelled = 0 AND i.is_deleted = 0 AND i.is_cancelled = 0
          AND h.or_date BETWEEN ? AND ?';

    private static function service(): string
    {
        return 'TRIM(REGEXP_REPLACE('.self::SERVICE_RAW.", '(?i)".self::COPY_SUFFIX."', ''))";
    }

    public static function normalizeService(string $raw): string
    {
        return trim((string) preg_replace('/'.self::COPY_SUFFIX.'/i', '', trim($raw)));
    }

    /** @return array{from:string,to:string,fund:string,service:string,code:string,mode:string} */
    public static function filters(array $in): array
    {
        $period = FinancialPeriod::of();
        $date = function ($v, string $fallback): string {
            $v = trim((string) $v);
            $d = DateTimeImmutable::createFromFormat('Y-m-d', $v);

            return ($d && $d->format('Y-m-d') === $v && $v >= '1900') ? $v : $fallback;
        };
        $from = $date($in['from'] ?? '', $period['from']);
        $to = $date($in['to'] ?? '', $period['to']);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $mode = (string) ($in['mode'] ?? '');

        return [
            'from' => $from, 'to' => $to,
            'fund' => trim((string) ($in['fund'] ?? '')),
            'service' => trim((string) ($in['service'] ?? '')),
            'code' => trim((string) ($in['code'] ?? '')),
            'mode' => PaymentMode::tryFrom((int) $mode) && $mode !== '' ? (string) (int) $mode : '',
        ];
    }

    /** @return array{0:string,1:array} the optional WHERE terms and every bound value */
    private static function where(array $f): array
    {
        $sql = '';
        $params = [$f['from'], $f['to']];
        foreach ([['fund', 'i.fund_no'], ['code', 'i.code']] as [$k, $col]) {
            if ($f[$k] !== '') {
                $sql .= " AND $col = ?";
                $params[] = $f[$k];
            }
        }
        if ($f['service'] !== '') {
            $sql .= ' AND '.self::service().' = ?';
            $params[] = $f['service'];
        }
        if ($f['mode'] !== '') {
            $sql .= ' AND h.trans_type = ?';
            $params[] = (int) $f['mode'];
        }
        [$office, $officeParams] = OfficeScope::sql('h.office_id');
        $sql .= $office;
        array_push($params, ...$officeParams);

        return [$sql, $params];
    }

    /** Everything the page shows for these filters. */
    public static function build(array $f): array
    {
        $kpis = self::kpis(self::summary($f));
        $grain = self::grain($f['from'], $f['to']);
        $services = self::ranked(self::breakdown($f, 'service', 15), $kpis['amount']);
        $funds = self::ranked(self::breakdown($f, 'fund'), $kpis['amount']);
        $modes = self::ranked(self::breakdown($f, 'mode'), $kpis['amount']);
        foreach ($modes as &$m) {
            $m['grp_name'] = PaymentMode::tryFrom((int) $m['grp_key'])?->shortLabel() ?? 'Type '.$m['grp_key'];
        }
        unset($m);

        $prev = self::previousWindow($f['from'], $f['to']);
        $prevAmount = self::summary($prev + $f)['amount'];

        return [
            'kpis' => $kpis,
            'grain' => $grain,
            'trend' => self::trend($f, $grain),
            'services' => $services,
            'funds' => $funds,
            'modes' => $modes,
            'comparison' => self::comparison($kpis['amount'], $prevAmount) + $prev,
            'top_service' => self::leader($services, 'amount'),
            'top_requested' => self::leader($services, 'receipts'),
            // Funds partition the receipts, so they must add up to the headline figure.
            'reconciles' => self::reconciles($funds, $kpis['amount']),
            'row_count' => self::transactionCount($f),
        ];
    }

    /** @return array{receipts:int,lines:int,units:?float,units_unknown_lines:int,amount:float} */
    public static function summary(array $f): array
    {
        [$where, $params] = self::where($f);
        $row = (array) (DB::selectOne(
            'SELECT COUNT(DISTINCT h.id) AS receipts, COUNT(*) AS lines_ct, SUM('.self::UNITS.') AS units,
                    SUM('.self::UNITS.' IS NULL) AS units_unknown_lines, COALESCE(SUM(i.amount), 0) AS amount '.self::BASE.$where,
            $params
        ) ?? []);

        return [
            'receipts' => (int) ($row['receipts'] ?? 0),
            'lines' => (int) ($row['lines_ct'] ?? 0),
            'units' => ($row['units'] ?? null) === null ? null : (float) $row['units'],
            'units_unknown_lines' => (int) ($row['units_unknown_lines'] ?? 0),
            'amount' => round((float) ($row['amount'] ?? 0), 2),
        ];
    }

    public static function trend(array $f, string $grain): array
    {
        [$where, $params] = self::where($f);
        [$bucket, $label] = match ($grain) {
            'month' => ["DATE_FORMAT(h.or_date, '%Y-%m-01')", "DATE_FORMAT(h.or_date, '%b %Y')"],
            'week' => ['DATE(h.or_date - INTERVAL WEEKDAY(h.or_date) DAY)', "CONCAT('Week of ', DATE_FORMAT(h.or_date - INTERVAL WEEKDAY(h.or_date) DAY, '%b %e'))"],
            default => ['DATE(h.or_date)', "DATE_FORMAT(h.or_date, '%b %e')"],
        };

        return array_map(fn ($r) => [
            'bucket' => $r->bucket, 'label' => $r->label, 'receipts' => (int) $r->receipts,
            'units' => $r->units === null ? null : (float) $r->units, 'amount' => (float) $r->amount,
        ], DB::select(
            "SELECT $bucket AS bucket, $label AS label, COUNT(DISTINCT h.id) AS receipts, SUM(".self::UNITS.') AS units,
                    COALESCE(SUM(i.amount), 0) AS amount '.self::BASE.$where.' GROUP BY bucket, label ORDER BY bucket',
            $params
        ));
    }

    /** Ranked breakdown by one fixed dimension; never built from user input. */
    public static function breakdown(array $f, string $by, int $limit = 0): array
    {
        [$where, $params] = self::where($f);
        [$key, $name] = match ($by) {
            'fund' => ['i.fund_no', 'MIN(i.fund_desc)'],
            'mode' => ['h.trans_type', 'MIN(h.trans_type)'],
            default => [self::service(), 'MIN(i.code)'],
        };
        $sql = "SELECT $key AS grp_key, $name AS grp_name, COUNT(DISTINCT h.id) AS receipts, COUNT(*) AS lines_ct,
                       SUM(".self::UNITS.') AS units, SUM('.self::UNITS.' IS NULL) AS units_unknown_lines,
                       COALESCE(SUM(i.amount), 0) AS amount '.self::BASE.$where.' GROUP BY grp_key ORDER BY amount DESC'
            .($limit > 0 ? ' LIMIT '.(int) $limit : '');

        return array_map(fn ($r) => (array) $r, DB::select($sql, $params));
    }

    /** One page of the receipt lines behind the figures. */
    public static function transactions(array $f, int $page): array
    {
        [$where, $params] = self::where($f);
        $params[] = self::PAGE_SIZE;
        $params[] = (max(1, $page) - 1) * self::PAGE_SIZE;

        $offices = OfficeScope::labels();

        return array_map(function ($r) use ($offices) {
            $r = (array) $r;
            $r['office'] = $offices[$r['office_id']] ?? '';
            $r['mode'] = PaymentMode::tryFrom((int) $r['trans_type'])?->shortLabel() ?? 'Type '.$r['trans_type'];
            $r['units'] = $r['units'] === null ? null : (float) $r['units'];
            $r['amount'] = (float) $r['amount'];

            return $r;
        }, DB::select(
            'SELECT h.office_id, h.or_no, h.or_date, h.payor, h.fund_no, h.trans_type, i.code, '.self::service().' AS service,
                    '.self::SERVICE_RAW.' AS descript_raw, i.amount, '.self::UNITS.' AS units '
            .self::BASE.$where.' ORDER BY h.or_date DESC, h.or_no DESC, i.id LIMIT ? OFFSET ?',
            $params
        ));
    }

    public static function transactionCount(array $f): int
    {
        [$where, $params] = self::where($f);

        return (int) DB::selectOne('SELECT COUNT(*) AS n '.self::BASE.$where, $params)->n;
    }

    /**
     * The services with at least one qualifying line under these filters (but not the service filter),
     * so an option is listed exactly when choosing it would return lines.
     *
     * @return list<string>
     */
    public static function serviceOptions(array $f): array
    {
        $f['service'] = '';
        [$where, $params] = self::where($f);
        $service = self::service();

        return array_map(fn ($r) => $r->service, DB::select("SELECT $service AS service ".self::BASE.$where." AND $service <> '' GROUP BY service ORDER BY service", $params));
    }

    /** @return array{first:?string,last:?string} */
    public static function dataRange(): array
    {
        $r = OfficeScope::table('or_headers')->where('is_deleted', 0)->where('is_cancelled', 0)->selectRaw('MIN(or_date) AS a, MAX(or_date) AS b')->first();

        return ['first' => $r->a, 'last' => $r->b];
    }

    /** Date shortcuts; the two period entries use the system's reporting periods. */
    public static function presets(?string $today = null): array
    {
        $now = $today ?: date('Y-m-d');
        $current = FinancialPeriod::of($now);
        $previous = FinancialPeriod::of(date('Y-m-d', strtotime($current['from'].' -1 day')));

        return [
            ['key' => 'today', 'label' => 'Today', 'from' => $now, 'to' => $now],
            ['key' => 'week', 'label' => 'This Week', 'from' => date('Y-m-d', strtotime('monday this week', strtotime($now))), 'to' => date('Y-m-d', strtotime('sunday this week', strtotime($now)))],
            ['key' => 'month', 'label' => 'This Month', 'from' => date('Y-m-01', strtotime($now)), 'to' => date('Y-m-t', strtotime($now))],
            ['key' => 'current', 'label' => 'Current Reporting Period'] + $current,
            ['key' => 'previous', 'label' => 'Previous Reporting Period'] + $previous,
        ];
    }

    /** Trend granularity from the period's length: a year is not 365 points, a fortnight is not one bar. */
    public static function grain(string $from, string $to): string
    {
        $days = (int) floor((strtotime($to) - strtotime($from)) / 86400) + 1;

        return $days <= 62 ? 'day' : ($days <= 366 ? 'week' : 'month');
    }

    /** The period right before the selected one, of equal length. */
    public static function previousWindow(string $from, string $to): array
    {
        $days = (int) floor((strtotime($to) - strtotime($from)) / 86400) + 1;

        return ['from' => date('Y-m-d', strtotime($from.' -'.$days.' days')), 'to' => date('Y-m-d', strtotime($from.' -1 day'))];
    }

    /** Averages are null, not 0, when there is nothing to divide by. */
    public static function kpis(array $s): array
    {
        $receipts = $s['receipts'];
        $units = $s['units'];

        return [
            'amount' => round($s['amount'], 2), 'receipts' => $receipts, 'lines' => $s['lines'], 'units' => $units,
            'units_unknown_lines' => $s['units_unknown_lines'], 'units_complete' => $s['units_unknown_lines'] === 0,
            'avg_per_receipt' => $receipts > 0 ? round($s['amount'] / $receipts, 2) : null,
            'units_per_receipt' => ($receipts > 0 && $units !== null) ? round($units / $receipts, 2) : null,
        ];
    }

    /** The change from the previous period as an amount and a percentage; no judgement of performance. */
    public static function comparison(float $current, float $previous): array
    {
        $change = round($current - $previous, 2);

        return [
            'previous' => round($previous, 2), 'change' => $change,
            'percent' => $previous > 0 ? round($change / $previous * 100, 1) : null,
            'direction' => abs($change) < 0.005 ? 'same' : ($change > 0 ? 'higher' : 'lower'),
        ];
    }

    /** Rows with a share of the total and a bar scaled to the largest row. */
    public static function ranked(array $rows, float $total): array
    {
        $max = $rows ? max(array_map(fn ($r) => (float) $r['amount'], $rows)) : 0.0;
        foreach ($rows as &$r) {
            $amt = (float) $r['amount'];
            $r['amount'] = round($amt, 2);
            $r['share'] = $total > 0 ? round($amt / $total * 100, 1) : 0.0;
            $r['bar'] = $max > 0 ? round($amt / $max * 100, 1) : 0.0;
            $r['units'] = $r['units'] === null ? null : (float) $r['units'];
            $r['receipts'] = (int) $r['receipts'];
        }

        return $rows;
    }

    public static function leader(array $rows, string $by): ?array
    {
        $best = null;
        foreach ($rows as $r) {
            if ($best === null || (float) $r[$by] > (float) $best[$by]) {
                $best = $r;
            }
        }

        return $best;
    }

    public static function reconciles(array $rows, float $total): bool
    {
        return abs(round(array_sum(array_column($rows, 'amount')), 2) - round($total, 2)) < 0.005;
    }
}
