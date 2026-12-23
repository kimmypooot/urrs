<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMode;
use App\Services\CollectionAnalysis;
use App\Support\OfficeScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Collection Analysis: how much was collected, how many requests, and which services account
 * for it. Figures are aggregated in SQL; the transactions behind them load only when asked.
 */
class CollectionAnalysisController extends Controller
{
    public function index(Request $request): Response
    {
        $f = CollectionAnalysis::filters($request->query());

        return Inertia::render('Reports/CollectionAnalysis', [
            'filters' => $f,
            'officeName' => OfficeScope::name(),
            'byOffice' => OfficeScope::labels() !== null,
            'presets' => CollectionAnalysis::presets(),
            'dataRange' => CollectionAnalysis::dataRange(),
            'funds' => fn () => DB::table('funds')->orderBy('fund_no')->get(['fund_no', 'fund_desc']),
            'modes' => collect(PaymentMode::cases())->map(fn ($m) => ['value' => (string) $m->value, 'label' => $m->shortLabel()])->all(),
            'serviceOptions' => fn () => CollectionAnalysis::serviceOptions($f),
            'analysis' => fn () => CollectionAnalysis::build($f),
            'rows' => Inertia::optional(fn () => ['page' => max(1, (int) $request->query('page', 1)), 'size' => CollectionAnalysis::PAGE_SIZE, 'total' => CollectionAnalysis::transactionCount($f), 'data' => CollectionAnalysis::transactions($f, (int) $request->query('page', 1))]),
        ]);
    }

    /** The same figures the page shows, as a spreadsheet (one calculation, so they cannot differ). */
    public function csv(Request $request): StreamedResponse
    {
        $f = CollectionAnalysis::filters($request->query());
        $d = CollectionAnalysis::build($f);
        $num = fn ($v): string => $v === null ? '' : number_format((float) $v, 2, '.', '');
        $put = fn ($out, array $row) => fputcsv($out, $row, ',', '"', '\\');

        $office = OfficeScope::name();

        return response()->streamDownload(function () use ($f, $d, $num, $put, $office) {
            $out = fopen('php://output', 'w');
            $put($out, ['Collection Analysis']);
            $put($out, ['Office', $office]);
            $put($out, ['Period', $f['from'].' to '.$f['to']]);
            foreach (['service' => 'Service', 'fund' => 'Fund', 'code' => 'Account code', 'mode' => 'Payment mode'] as $k => $label) {
                if ($f[$k] !== '') {
                    $put($out, [$label, $k === 'mode' ? PaymentMode::from((int) $f[$k])->shortLabel() : $f[$k]]);
                }
            }
            $k = $d['kpis'];
            $put($out, []);
            $put($out, ['Total collections', $num($k['amount'])]);
            $put($out, ['Requests (receipts)', $k['receipts']]);
            $put($out, ['Copies / units', $k['units'] === null ? 'not determinable' : $k['units']]);
            if ($k['units_unknown_lines'] > 0) {
                $put($out, ['Lines whose copies cannot be derived', $k['units_unknown_lines']]);
            }
            $put($out, ['Average per request', $num($k['avg_per_receipt'])]);
            foreach (['services' => 'By service', 'funds' => 'By fund', 'modes' => 'By payment mode'] as $key => $title) {
                $put($out, []);
                $put($out, [$title]);
                $put($out, ['Name', 'Requests', 'Copies', 'Amount', 'Share %']);
                foreach ($d[$key] as $r) {
                    $put($out, [$key === 'services' ? $r['grp_key'] : $r['grp_name'], $r['receipts'], $r['units'] ?? 'not determinable', $num($r['amount']), $r['share']]);
                }
            }
            $put($out, []);
            $put($out, ['Collection trend ('.$d['grain'].')']);
            $put($out, ['Period', 'Requests', 'Copies', 'Amount']);
            foreach ($d['trend'] as $t) {
                $put($out, [$t['label'], $t['receipts'], $t['units'] ?? '', $num($t['amount'])]);
            }
            fclose($out);
        }, 'Collection_Analysis_'.$f['from'].'_to_'.$f['to'].OfficeScope::fileTag().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
