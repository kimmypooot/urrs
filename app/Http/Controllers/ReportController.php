<?php

namespace App\Http\Controllers;

use App\Services\Reports\CashBook;
use App\Services\Reports\DailyCollection;
use App\Services\Reports\Dcar;
use App\Services\Reports\DetailedCollection;
use App\Services\Reports\FundRemittance;
use App\Services\Reports\Raaf;
use App\Services\Reports\Remarks;
use App\Services\Reports\Signatories;
use App\Services\Reports\SummaryCollection;
use App\Support\CashBookPdf;
use App\Support\CollectionPdf;
use App\Support\DcarPdf;
use App\Support\FinancialPeriod;
use App\Support\FundRemittancePdf;
use App\Support\OfficeScope;
use App\Support\RaafPdf;
use App\Support\SummaryPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    /** Daily Collection: all receipts issued on a date, grouped, with the day's total and remarks. */
    public function daily(Request $request): Response
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? null;

        return Inertia::render('Reports/Daily', [
            'date' => $date ?? now()->toDateString(),
            'searched' => $date !== null,
            'report' => DailyCollection::for($date ?? now()->toDateString()),
            'agency' => $this->agency(),
            'generated' => ['by' => $request->user()->name, 'at' => now()->format('m/d/Y h:i A')],
        ]);
    }

    /** The count as posted: per fund, numbers only. */
    private function dcarRules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'counts' => ['nullable', 'array'],
            'counts.*' => ['array'],
            'counts.*.*' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** DCAR: system totals per fund for a date, the cashier's count, and the status of each. */
    public function dcar(Request $request): Response
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? now()->toDateString();

        return Inertia::render('Reports/Dcar', [
            'date' => $date,
            'funds' => Dcar::summary($date),
            'saved' => (object) Dcar::savedCounts($date),
            'report' => Dcar::saved($date),
            'remarks' => Remarks::forDate($date),
            'signatories' => Signatories::forReports(),
            'denoms' => Dcar::DENOMS,
            'agency' => $this->agency(),
        ]);
    }

    /** Recompute from the posted count (never from the browser's totals), then create or replace the date's report. */
    public function dcarSave(Request $request): RedirectResponse
    {
        $in = $request->validate($this->dcarRules());

        $computed = Dcar::compute($in['date'], $in['counts'] ?? [], $in['remarks'] ?? null);
        $action = Dcar::save($in['date'], $computed, $request->user()->username);

        return to_route('reports.dcar', ['date' => $in['date']])->with('status', 'DCAR '.$action.' for '.date('F j, Y', strtotime($in['date'])).'. Overall status: '.$computed['report']['grand_status'].'.');
    }

    /** The PDF, from the counts in the query string (so it can be printed before saving). Remarks come from the database. */
    public function dcarPdf(Request $request): HttpResponse
    {
        $in = $request->validate($this->dcarRules());
        $date = $in['date'];
        $computed = Dcar::compute($date, $in['counts'] ?? [], $in['remarks'] ?? null);
        $sign = Signatories::forReports();

        $pdf = (new DcarPdf)->render([
            'W' => 185.0, 'agencyName' => $this->agency(), 'date' => $date,
            'funds' => $computed['funds'], 'rep' => $computed['report'], 'cdRemarks' => Remarks::forDate($date),
            'preparedName' => $sign['prepared']['name'], 'preparedDesig' => $sign['prepared']['designation'],
            'approvedName' => $sign['approved']['name'], 'approvedDesig' => $sign['approved']['designation'],
            'generatedBy' => $request->user()->name, 'generatedAt' => now()->format('m/d/Y h:i A'),
            'lm' => 12.7, 'rm' => 12.7 + 185.0, 'tm' => 25.4, 'h' => 5.4, 'col1' => 110, 'col2' => 75,
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->has('download') ? 'attachment' : 'inline').'; filename="DCAR_'.str_replace('-', '', $date).OfficeScope::fileTag().'.pdf"',
        ]);
    }

    /** The period as asked (default: the reporting period of today). */
    private function period(Request $request): array
    {
        $in = $request->validate(['date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from']]);
        $default = FinancialPeriod::of();

        return [$in['date_from'] ?? $default['from'], $in['date_to'] ?? $default['to']];
    }

    /** Detailed Collection (Report of Collection): every receipt line in a period, one column per fund. */
    public function detailed(Request $request): Response
    {
        [$from, $to] = $this->period($request);
        $data = DetailedCollection::for($from, $to);

        return Inertia::render('Reports/Detailed', [
            'from' => $from, 'to' => $to, 'searched' => $request->hasAny(['date_from', 'date_to']),
            'funds' => $data['funds'], 'rows' => $data['rows'], 'grand' => $data['grand'], 'byOffice' => $data['by_office'],
            'agency' => $this->agency(),
            'generated' => ['by' => $request->user()->name, 'at' => now()->format('m/d/Y h:i A')],
        ]);
    }

    public function detailedPdf(Request $request): HttpResponse|RedirectResponse
    {
        [$from, $to] = $this->period($request);
        $data = DetailedCollection::for($from, $to);

        if (! $data['rows']) {
            return to_route('reports.collection', ['date_from' => $from, 'date_to' => $to]);
        }

        $sign = Signatories::forReports();
        $pdf = (new CollectionPdf)->render([
            'from' => $from, 'to' => $to, 'funds' => $data['funds'], 'grandByFund' => $data['grand'], 'orRanges' => $data['or_ranges'], 'byOffice' => $data['by_office'],
            'rows' => array_map(fn ($r) => ['date' => $r['date'] ? date('M. j, Y', strtotime($r['date'])) : ''] + $r, $data['rows']),
            'agencyName' => $this->agency(),
            'preparedName' => $sign['prepared']['name'], 'preparedDesig' => $sign['prepared']['designation'],
            'approvedName' => $sign['approved']['name'], 'approvedDesig' => $sign['approved']['designation'],
            'generatedBy' => $request->user()->name, 'generatedAt' => now()->format('m/d/Y h:i A'),
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->has('download') ? 'attachment' : 'inline').'; filename="DetailedCollection_'.now()->format('Ymd_His').OfficeScope::fileTag().'.pdf"',
        ]);
    }

    private function agency(): string
    {
        return OfficeScope::agency();
    }

    /** For the cash book, which prints the office on a line of its own. */
    private function agencyOnly(): string
    {
        return DB::table('settings')->where('setting_key', 'agency_name')->value('setting_value') ?: 'CIVIL SERVICE COMMISSION';
    }

    /** Fund Remittance: the Trust, Training and CFAG funds as the remittance forms. */
    public function fundRemittance(Request $request): Response
    {
        [$from, $to] = $this->period($request);
        $report = FundRemittance::for($from, $to);

        return Inertia::render('Reports/FundRemittance', [
            'from' => $from, 'to' => $to, 'searched' => $request->hasAny(['date_from', 'date_to']),
            'hasData' => FundRemittance::hasData($report), 'report' => $report,
            'agency' => $this->agency(), 'signatories' => Signatories::forReports(),
            'generated' => ['by' => $request->user()->name, 'at' => now()->format('m/d/Y h:i A')],
        ]);
    }

    public function fundRemittancePdf(Request $request): HttpResponse|RedirectResponse
    {
        [$from, $to] = $this->period($request);
        $report = FundRemittance::for($from, $to);

        if (! FundRemittance::hasData($report)) {
            return to_route('reports.fund-remittance', ['date_from' => $from, 'date_to' => $to]);
        }

        $sign = Signatories::forReports();
        $pdf = (new FundRemittancePdf)->render([
            'from' => $from, 'to' => $to, 'report' => $report, 'agencyName' => $this->agency(),
            'prepared' => $sign['prepared'], 'approved' => $sign['approved'],
            'generatedBy' => $request->user()->name, 'generatedAt' => now()->format('m/d/Y h:i A'),
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->has('download') ? 'attachment' : 'inline').'; filename="FundRemittance_'.now()->format('Ymd_His').OfficeScope::fileTag().'.pdf"',
        ]);
    }

    /** RAAF: receipt-booklet movement and collections against deposits, with remarks and signatories kept per period. */
    public function raaf(Request $request): Response
    {
        [$from, $to] = $this->period($request);
        $saved = Raaf::saved($from, $to);

        return Inertia::render('Reports/Raaf', [
            'from' => $from, 'to' => $to, 'saved' => $saved !== null,
            'booklets' => Raaf::booklets($from, $to), 'summary' => Raaf::summary($from, $to),
            'signatories' => OfficeScope::table('signatories')->orderBy('signat_name')->get(['id', 'signat_name', 'designation']),
            'form' => ['director_id' => $saved->director_id ?? null, 'preparer_id' => $saved->preparer_id ?? null, 'remarks' => $saved->remarks ?? ''],
            'agency' => $this->agency(),
        ]);
    }

    public function raafSave(Request $request): RedirectResponse
    {
        $in = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'], 'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'director_id' => ['nullable', 'integer', 'exists:signatories,id'], 'preparer_id' => ['nullable', 'integer', 'exists:signatories,id'],
        ]);

        Raaf::save($in['date_from'], $in['date_to'], trim($in['remarks'] ?? ''), $in['director_id'] ?? null, $in['preparer_id'] ?? null, $request->user()->username);

        return to_route('reports.raaf', ['date_from' => $in['date_from'], 'date_to' => $in['date_to']])->with('status', 'Report details saved for this period.');
    }

    public function raafPdf(Request $request): HttpResponse
    {
        [$from, $to] = $this->period($request);
        $saved = Raaf::saved($from, $to);
        $person = fn ($id) => ($p = Raaf::signatory($id)) ? (array) $p : null;

        $pdf = (new RaafPdf)->render([
            'from' => $from, 'to' => $to, 'booklets' => Raaf::booklets($from, $to), 'summary' => Raaf::summary($from, $to),
            'director' => $person($saved->director_id ?? null), 'preparer' => $person($saved->preparer_id ?? null),
            'remarks' => (string) ($saved->remarks ?? ''), 'agency' => $this->agency(),
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->has('download') ? 'attachment' : 'inline').'; filename="AccountableForms_'.$from.'_to_'.$to.OfficeScope::fileTag().'.pdf"',
        ]);
    }

    /** Summary Collection: per fund, what was collected under each account code and description in a period. */
    public function summary(Request $request): Response
    {
        [$from, $to] = $this->period($request);
        $data = SummaryCollection::for($from, $to);

        return Inertia::render('Reports/Summary', [
            'agency' => $this->agency(),
            'from' => $from, 'to' => $to, 'funds' => $data['funds'], 'grand' => $data['grand'],
            'signatories' => Signatories::forReports(),
            'generated' => ['by' => $request->user()->name, 'at' => now()->format('m/d/Y h:i A')],
        ]);
    }

    public function summaryPdf(Request $request): HttpResponse|RedirectResponse
    {
        [$from, $to] = $this->period($request);
        $data = SummaryCollection::for($from, $to);

        if (! $data['funds']) {
            return to_route('reports.summary', ['date_from' => $from, 'date_to' => $to]);
        }

        $sign = Signatories::forReports();
        $pdf = (new SummaryPdf)->render([
            'from' => $from, 'to' => $to, 'funds' => $data['funds'], 'agencyName' => $this->agency(),
            'preparedName' => $sign['prepared']['name'], 'preparedDesig' => $sign['prepared']['designation'],
            'approvedName' => $sign['approved']['name'], 'approvedDesig' => $sign['approved']['designation'],
            'generatedBy' => $request->user()->name, 'generatedAt' => now()->format('m/d/Y h:i A'),
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->has('download') ? 'attachment' : 'inline').'; filename="SummaryCollection_'.now()->format('Ymd_His').OfficeScope::fileTag().'.pdf"',
        ]);
    }

    /** The cash book's filters: the period and, optionally, one fund. */
    private function cashBookFilters(Request $request): array
    {
        [$from, $to] = $this->period($request);
        $fund = $request->validate(['fund_no' => ['nullable', 'string', 'max:5']])['fund_no'] ?? null;

        return [$from, $to, $fund ?: null];
    }

    /** What the cash book header names: the approving officer, and the signed-in person's office. */
    private function cashBookHeader(): array
    {
        $officer = Signatories::forReports()['approved'];

        return ['officerName' => $officer['name'], 'officerDesig' => $officer['designation'], 'officeName' => OfficeScope::name()];
    }

    /** Official Cash Book: every receipt line per fund, by date, with daily and period totals. */
    public function cashbook(Request $request): Response
    {
        [$from, $to, $fund] = $this->cashBookFilters($request);
        $header = $this->cashBookHeader();

        return Inertia::render('Reports/Cashbook', [
            'from' => $from, 'to' => $to, 'fundNo' => $fund ?? '',
            'fundOptions' => DB::table('funds')->orderBy('fund_no')->get(['fund_no', 'fund_desc']),
            'book' => CashBook::for($from, $to, $fund), 'byOffice' => OfficeScope::labels() !== null,
            'officer' => ['name' => $header['officerName'], 'designation' => $header['officerDesig']], 'officeName' => $header['officeName'],
            'agency' => $this->agencyOnly(),
            'generated' => ['by' => $request->user()->name, 'at' => now()->format('m/d/Y h:i A')],
        ]);
    }

    public function cashbookPdf(Request $request): HttpResponse|RedirectResponse
    {
        [$from, $to, $fund] = $this->cashBookFilters($request);
        $funds = CashBook::for($from, $to, $fund);

        if (! $funds) {
            return to_route('reports.cashbook', array_filter(['date_from' => $from, 'date_to' => $to, 'fund_no' => $fund]));
        }

        $pdf = (new CashBookPdf)->render([
            'from' => $from, 'to' => $to, 'funds' => $funds, 'byOffice' => OfficeScope::labels() !== null, 'agencyName' => $this->agencyOnly(), 'fundLabel' => $fund ? 'Fund '.$fund : 'All Types of Funds',
            'generatedBy' => $request->user()->name, 'generatedAt' => now()->format('m/d/Y h:i A'),
        ] + $this->cashBookHeader());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->has('download') ? 'attachment' : 'inline').'; filename="CashBook_'.now()->format('Ymd_His').OfficeScope::fileTag().'.pdf"',
        ]);
    }
}
