<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Services\DepositSummary;
use App\Services\DepositVariance;
use App\Services\Reports\Signatories;
use App\Support\DepositsPdf;
use App\Support\FinancialPeriod;
use App\Support\OfficeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Collections & Deposits: what each fund collected on each day against what was deposited,
 * the variance between them, and the remark the office keeps for the day.
 */
class DepositController extends Controller
{
    private const REMARK_MAX = 1000;

    /** The extra details each deposit mode needs, as meta_key => label. */
    private const META = [
        'EFT' => ['source' => 'EFT source', 'ref_no' => 'reference number'],
        'CHECK' => ['bank' => 'bank name', 'chk_no' => 'check number'],
        'LDDAP' => ['office' => 'office name', 'lddap_no' => 'LDDAP-ADA number'],
    ];

    public function index(Request $request): Response
    {
        [$from, $to, $fundNo] = $this->filters($request);
        $byFund = DepositSummary::byFund($from, $to, $fundNo);

        return Inertia::render('Deposits/Index', [
            'filters' => ['from' => $from, 'to' => $to, 'fund_no' => $fundNo],
            'byFund' => $byFund,
            'totals' => DepositSummary::totals($byFund ? array_merge(...array_column($byFund, 'rows')) : []),
            'byOffice' => OfficeScope::labels() !== null,
            'remarkOnly' => DepositSummary::remarkOnly($from, $to, $fundNo, $byFund),
            'funds' => DB::table('funds')->orderBy('fund_no')->get(['fund_no', 'fund_desc']),
            'modes' => DB::table('deposit_modes')->orderBy('sort_order')->get(['code', 'label']),
            'meta' => collect(self::META)->map(fn ($fields) => collect($fields)->map(fn ($label, $key) => ['key' => $key, 'label' => ucfirst($label)])->values()),
            'remarkMax' => self::REMARK_MAX,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $by = $request->user()->username;

        $id = DB::transaction(function () use ($data, $by) {
            $id = OfficeScope::table('collection_deposits')->insertGetId([
                'collection_date' => $data['collection_date'], 'fund_no' => $data['fund_no'], 'deposit_date' => $data['deposit_date'],
                'mode_code' => $data['mode_code'], 'amount' => $data['amount'], 'remarks' => $data['remarks'], 'created_by' => $by, 'office_id' => OfficeScope::ownerId(),
            ]);
            $this->saveMeta($id, $data['meta']);

            return $id;
        });
        AuditEntry::record('deposit_create', 'collection_deposits', (string) $id, null, collect($data)->except('meta')->all(), $by, "Deposit #{$id} [{$data['fund_no']}] created for {$data['collection_date']}");

        return $this->done('Deposit saved successfully.', $data['collection_date']);
    }

    public function update(Request $request, int $deposit): RedirectResponse
    {
        $old = OfficeScope::table('collection_deposits')->where('id', $deposit)->where('is_deleted', 0)->first();
        abort_unless($old, 404);
        $old->office_id && OfficeScope::saveFor($old->office_id);   // the deposit's own office, whichever are shown
        $data = $this->validated($request, false);
        $by = $request->user()->username;

        DB::transaction(function () use ($deposit, $data, $by) {
            OfficeScope::table('collection_deposits')->where('id', $deposit)->update([
                'deposit_date' => $data['deposit_date'], 'mode_code' => $data['mode_code'], 'amount' => $data['amount'], 'remarks' => $data['remarks'], 'updated_by' => $by,
            ]);
            DB::table('deposit_metadata')->where('deposit_id', $deposit)->delete();
            $this->saveMeta($deposit, $data['meta']);
        });
        AuditEntry::record('deposit_update', 'collection_deposits', (string) $deposit, (array) $old, collect($data)->except('meta')->all(), $by, "Deposit #{$deposit} updated");

        return $this->done('Deposit updated successfully.', $old->collection_date);
    }

    public function destroy(Request $request, int $deposit): RedirectResponse
    {
        $row = OfficeScope::table('collection_deposits')->where('id', $deposit)->where('is_deleted', 0)->first();
        abort_unless($row, 404);
        $row->office_id && OfficeScope::saveFor($row->office_id);

        OfficeScope::table('collection_deposits')->where('id', $deposit)->update(['is_deleted' => 1, 'updated_by' => $request->user()->username]);
        AuditEntry::record('deposit_delete', 'collection_deposits', (string) $deposit, (array) $row, null, $request->user()->username, "Deposit #{$deposit} deleted for {$row->collection_date} [{$row->fund_no}]");

        return back()->with('status', 'Deposit record deleted.');
    }

    /** Saves, or with `clear` removes, the remark for a fund and collection date. No deposit is needed. */
    public function remark(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'collection_date' => ['required', 'date_format:Y-m-d'],
            'fund_no' => ['required', 'exists:funds,fund_no'],
            'remarks' => ['nullable', 'string'],
            'clear' => ['boolean'],
        ], ['collection_date.required' => 'Collection date is required.', 'fund_no.required' => 'Please choose a fund.', 'fund_no.exists' => 'Please choose a fund.']);

        $text = $request->boolean('clear') ? '' : self::normalize((string) ($data['remarks'] ?? ''));
        if (($length = mb_strlen($text, 'UTF-8')) > self::REMARK_MAX) {
            return back()->withErrors(['remarks' => 'Remarks are limited to '.self::REMARK_MAX." characters; yours is {$length}. Please shorten it. Nothing has been saved."]);
        }

        $by = $request->user()->username;
        $existing = OfficeScope::table('collection_remarks')->where('collection_date', $data['collection_date'])->where('fund_no', $data['fund_no'])->first();
        $before = $existing ? (string) $existing->remarks : null;
        if (($before === null && $text === '') || $before === $text) {
            return back()->with('status', 'No change: the remarks are already as entered.');
        }

        $row = ['collection_date' => $data['collection_date'], 'fund_no' => $data['fund_no']];
        $existing = OfficeScope::table('collection_remarks')->where($row);
        $existing->exists()
            ? $existing->update(['remarks' => $text, 'updated_by' => $by])
            : DB::table('collection_remarks')->insert($row + ['remarks' => $text, 'created_by' => $by, 'updated_by' => $by, 'office_id' => OfficeScope::ownerId()]);
        $action = $text === '' ? 'cleared' : ($before === null || $before === '' ? 'created' : 'updated');
        AuditEntry::record('collection_remark_'.$action, 'collection_remarks', "{$data['fund_no']}:{$data['collection_date']}", $before === null ? null : ['remarks' => $before], ['remarks' => $text], $by, "Remarks {$action} for {$data['collection_date']} [{$data['fund_no']}] (".mb_strlen($text, 'UTF-8').' characters)');

        return back()->with('status', match ($action) {
            'created' => 'Remarks saved. No deposit was recorded and no total was changed.',
            'updated' => 'Remarks updated. No deposit was recorded and no total was changed.',
            default => 'Remarks cleared.',
        });
    }

    public function pdf(Request $request): HttpResponse
    {
        [$from, $to, $fundNo] = $this->filters($request);
        $byFund = DepositSummary::byFund($from, $to, $fundNo);
        $totals = DepositSummary::totals($byFund ? array_merge(...array_column($byFund, 'rows')) : []);

        $pdf = DepositsPdf::render(
            $byFund, $totals, $from, $to,
            OfficeScope::agency('CIVIL SERVICE COMMISSION REGIONAL OFFICE VIII'),
            $request->user()->name ?: $request->user()->username,
            Signatories::forReports(),
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->has('download') ? 'attachment' : 'inline')."; filename=\"Collections_Deposits_{$from}_to_{$to}".OfficeScope::fileTag().'.pdf"',
        ]);
    }

    /** Every fund in the period, one line per deposit (a day with none still gets a line). */
    public function csv(Request $request): StreamedResponse
    {
        [$from, $to] = $this->filters($request);
        $byFund = DepositSummary::byFund($from, $to);
        $totals = DepositSummary::totals($byFund ? array_merge(...array_column($byFund, 'rows')) : []);
        $num = fn ($v): string => number_format((float) $v, 2, '.', '');
        $office = self::safe(OfficeScope::name());
        $names = DB::table('offices')->pluck('office_name', 'id');
        $put = fn ($out, array $row, ?string $last = null) => fputcsv($out, [...$row, $last ?? $office], ',', '"', '\\'); // every line names the office

        return response()->streamDownload(function () use ($byFund, $totals, $num, $put, $names) {
            $out = fopen('php://output', 'w');
            $put($out, ['Fund', 'Collection Date', 'OR Numbers', 'Total Collections', 'Mode of Deposit', 'Deposit Date', 'Amount Deposited', 'Daily Deposit Variance', 'Status', 'Explanation'], 'Office');
            foreach ($byFund as $fund) {
                $label = $fund['fund_no'].' - '.trim($fund['fund_desc']);
                foreach ($fund['rows'] as $row) {
                    $status = DepositVariance::statusLabel((string) $row['status'], (bool) $row['has_deposits']);
                    $whose = isset($names[$row['office_id']]) ? self::safe((string) $names[$row['office_id']]) : null;
                    if (! $row['deposits']) {
                        $put($out, [self::safe($label), $row['collection_date'], $row['or_range_display'], $num($row['total_collections']), '', '', '', $num($row['daily_variance']), $status, self::safe($row['explanation'])], $whose);

                        continue;
                    }
                    foreach ($row['deposits'] as $i => $d) {
                        $first = $i === 0;
                        // Text goes through safe(); amounts do not, so a variance such as -250.00 stays a number.
                        $put($out, [
                            $first ? self::safe($label) : '', $first ? $row['collection_date'] : '', $first ? $row['or_range_display'] : '', $first ? $num($row['total_collections']) : '',
                            self::safe((string) $d['mode_label']), $d['deposit_date'], $num($d['amount']),
                            $first ? $num($row['daily_variance']) : '', $first ? $status : '', $first ? self::safe($row['explanation']) : '',
                        ], $whose);
                    }
                }
                $put($out, ['SUBTOTAL - '.$label, '', '', $num($fund['subtotals']['total_collections']), '', '', $num($fund['subtotals']['total_deposits']), $num($fund['subtotals']['overall_variance']), DepositVariance::statusLabel((string) $fund['subtotals']['status']), '']);
            }
            $put($out, ['GRAND TOTAL', '', '', $num($totals['total_collections']), '', '', $num($totals['total_deposits']), $num($totals['overall_variance']), DepositVariance::statusLabel((string) $totals['status']), '']);
            fclose($out);
        }, 'Collections_Deposits_'.date('Ymd_His').OfficeScope::fileTag().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-cache']);
    }

    /** @return array{0:string,1:string,2:string} from, to, fund */
    private function filters(Request $request): array
    {
        $f = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'fund_no' => ['nullable', 'string', 'max:5']]);
        $period = FinancialPeriod::of();

        return [$f['from'] ?? $period['from'], $f['to'] ?? $period['to'], (string) ($f['fund_no'] ?? '')];
    }

    /** The deposit's fields, with the details its mode needs. */
    private function validated(Request $request, bool $adding): array
    {
        $rules = [
            'deposit_date' => ['required', 'date_format:Y-m-d'],
            'mode_code' => ['required', Rule::exists('deposit_modes', 'code')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
        if ($adding) {
            $rules += ['collection_date' => ['required', 'date_format:Y-m-d'], 'fund_no' => ['required', 'exists:funds,fund_no']];
        }
        $messages = ['deposit_date.required' => 'Deposit date is required.', 'mode_code.required' => 'Deposit mode is required.', 'amount.gt' => 'Amount must be greater than zero.'];

        $mode = (string) $request->input('mode_code');
        foreach (self::META[$mode] ?? [] as $key => $label) {
            $rules["meta.{$key}"] = ['required', 'string', 'max:255'];
            $messages["meta.{$key}.required"] = 'Enter the '.$label.'.';
        }

        $data = $request->validate($rules, $messages);
        $data['amount'] = round((float) $data['amount'], 2);
        $data['remarks'] = trim((string) ($data['remarks'] ?? '')) ?: null;
        $data['meta'] = array_map('trim', array_intersect_key($data['meta'] ?? [], self::META[$mode] ?? []));

        return $data;
    }

    private function saveMeta(int $depositId, array $meta): void
    {
        foreach ($meta as $key => $value) {
            if ($value !== '') {
                DB::table('deposit_metadata')->insert(['deposit_id' => $depositId, 'meta_key' => $key, 'meta_value' => $value]);
            }
        }
    }

    /** Saved; warns when the day has more deposited than collected. */
    private function done(string $message, string $date): RedirectResponse
    {
        $collected = DepositSummary::collected($date);
        $deposited = DepositSummary::deposited($date);
        if ($deposited > $collected) {
            return back()->with('status', rtrim($message, '.').'. Note: total deposits ('.number_format($deposited, 2).') exceed total collections ('.number_format($collected, 2).') for this date.');
        }

        return back()->with('status', $message);
    }

    private static function normalize(string $raw): string
    {
        $s = str_replace(["\r\n", "\r"], "\n", mb_convert_encoding($raw, 'UTF-8', 'UTF-8'));

        return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s) ?? $s);
    }

    /** A cell that starts like a formula gets a leading apostrophe, so a spreadsheet shows it as text. */
    private static function safe(string $v): string
    {
        return preg_match('/^\'*[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v;
    }
}
