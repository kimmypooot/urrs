<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Support\FinancialPeriod;
use App\Support\Legacy\LegacyCutoff;
use App\Support\Legacy\LegacyExportHistory;
use App\Support\Legacy\LegacyExportPackageException;
use App\Support\Legacy\LegacyExportPackager;
use App\Support\Legacy\LegacyExportService;
use App\Support\Legacy\PhpZip;
use App\Support\OfficeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Legacy System Export: issued receipts as ORREC.DBF and ORDET.DBF for the legacy receipt system.
 * Preview first, then generate: the files are checked and reconciled before anyone can download them.
 */
class LegacyExportController extends Controller
{
    private const KEEP_DAYS = 30;

    private function packager(): LegacyExportPackager
    {
        return new LegacyExportPackager(storage_path('app/legacy_exports'));
    }

    private function valid(mixed $from, mixed $to): bool
    {
        foreach ([$from, $to] as $d) {
            if (! is_string($d) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return false;
            }
        }

        return $from <= $to;
    }

    /** The reason a period cannot be exported, or null. */
    private function refusal(string $from, ?string $cutoff): ?string
    {
        if ($cutoff === null && $without = LegacyCutoff::officesWithout()) {
            return 'All offices cannot be exported together: no Legacy Cutoff Date is set for '.implode(', ', $without).'. Choose one office at the top of the page, or set the missing dates in System Settings.';
        }
        if ($cutoff === null) {
            return 'The Legacy Cutoff Date has not been set, so nothing can be exported yet. An administrator sets it in System Settings: the last day the legacy OR system of this office issued receipts of its own.';
        }
        if (! (new LegacyExportService)->periodAfterLegacy($from, $cutoff)) {
            return sprintf('This coverage period cannot be exported. The legacy system already holds its own receipts up to %s, and some of them were also recorded in URRS. Exporting a period that starts on or before that date would add those receipts twice and double the totals in the COA report. Choose a period that starts after %1$s.', date('F j, Y', strtotime($cutoff)));
        }

        return null;
    }

    public function index(Request $request): Response
    {
        $cutoff = LegacyCutoff::forExport();
        $period = FinancialPeriod::of(date('Y-m-d'));
        $from = (string) $request->query('from', $period['from']);
        $to = (string) $request->query('to', $period['to']);
        $error = null;
        $summary = null;
        if ($request->has('from') || $request->has('to')) {
            $error = ! $this->valid($from, $to)
                ? 'Enter a valid coverage period: two real calendar dates, with the start date on or before the end date.'
                : $this->refusal($from, $cutoff);
            if ($error === null) {
                $summary = $this->build($from, $to)['summary'];
            }
        }

        return Inertia::render('Legacy/Export', [
            'from' => $from, 'to' => $to, 'cutoff' => $cutoff, 'error' => $error, 'summary' => $summary,
            'history' => (new LegacyExportHistory)->recent(15), 'showOffice' => OfficeScope::seesAllOffices(),
            'zipOk' => PhpZip::available(), 'keepDays' => self::KEEP_DAYS,
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $d = $request->validate(['from' => ['required', 'string'], 'to' => ['required', 'string'], 'fingerprint' => ['required', 'string']]);
        $from = $d['from'];
        $to = $d['to'];
        $back = fn (string $msg) => redirect('/maintenance/legacy-export?'.http_build_query(['from' => $from, 'to' => $to]))->with('error', $msg);

        if (! $this->valid($from, $to)) {
            return $back('Enter a valid coverage period.');
        }
        if ($why = $this->refusal($from, LegacyCutoff::forExport())) {
            return $back($why);
        }
        if (! PhpZip::available()) {
            return $back('The files were not generated. '.PhpZip::MISSING.' No URRS receipt data was changed.');
        }
        try {
            $res = $this->build($from, $to);
        } catch (Throwable $e) {
            Log::error('Legacy export (rebuild) failed: '.$e->getMessage());

            return $back('The legacy database files could not be generated because of a system problem. No URRS receipt data was changed. Please try again.');
        }
        $s = $res['summary'];
        if (! $s['exportable']) {
            return $back('The files were not generated. Correct the problems listed, then preview again.');
        }
        if (! hash_equals($s['fingerprint'], $d['fingerprint'])) {
            return $back('The receipts for this period changed after you previewed them, so the files were not generated. Review the updated preview and confirm again.');
        }
        $missing = [];
        if (! $request->boolean('confirm_reviewed')) {
            $missing[] = 'confirm that you reviewed the preview and reconciliation';
        }
        if ($s['truncations_acceptable'] && ! $request->boolean('confirm_shortened')) {
            $missing[] = 'confirm that you accept the shortened values listed';
        }
        if (! $s['prior']['first_export'] && ! $request->boolean('confirm_reexport')) {
            $missing[] = 'confirm that you want to export receipts that were exported before';
        }
        if ($missing) {
            return $back('The files were not generated. Before generating, please '.implode('; ', $missing).'.');
        }

        $history = new LegacyExportHistory;
        $by = $request->user()->username;
        $start = $history->start(['from' => $from, 'to' => $to, 'orrec' => $s['orrec_count'], 'ordet' => $s['ordet_count'], 'total' => $s['total'], 'truncated' => count($s['truncations']), 'user' => $by]);
        $code = $start['code'];
        $packager = $this->packager();
        try {
            $manifest = $packager->build($code, ['from' => $from, 'to' => $to, 'orrec' => $res['orrec'], 'ordet' => $res['ordet'], 'total' => $s['total']]);
            $history->markGenerated($start['id'], $manifest, $res['members']);
        } catch (Throwable $e) {
            $details = $e instanceof LegacyExportPackageException ? $e->details : [];
            Log::error("Legacy export {$code} failed: ".$e->getMessage().($details ? ' | '.implode(' | ', $details) : ''));
            isset($manifest['zip_path']) && @unlink($manifest['zip_path']);
            $history->markFailed($start['id'], $e->getMessage().($details ? ' | '.implode(' | ', $details) : ''), (bool) $details);
            AuditEntry::record('legacy_export_failed', 'legacy_exports', $code, null, ['period' => compact('from', 'to')], $by, "Legacy export {$code} failed; no files were produced.", OfficeScope::filterId());

            return $back("The legacy database files could not be generated. No URRS receipt data was changed. Contact the system administrator and quote Export ID {$code}.");
        }
        AuditEntry::record('legacy_export_generate', 'legacy_exports', $code, null, [
            'period' => compact('from', 'to'), 'orrec_count' => $s['orrec_count'], 'ordet_count' => $s['ordet_count'], 'total' => $s['total'],
            'truncated_count' => count($s['truncations']), 'files' => array_column($manifest['files'], 'name'),
        ], $by, sprintf('Legacy export %s generated for %s to %s: %d ORREC / %d ORDET record(s), total %s.', $code, $from, $to, $s['orrec_count'], $s['ordet_count'], number_format($s['total'], 2)), OfficeScope::filterId());
        try {
            $packager->purgeOlderThan(self::KEEP_DAYS);
        } catch (Throwable $e) {
            Log::warning('Legacy export package clean-up failed: '.$e->getMessage());
        }

        return redirect("/maintenance/legacy-export/result/{$code}");
    }

    public function result(string $code): Response|RedirectResponse
    {
        $export = $this->completed($code);
        if ($export === null) {
            return redirect('/maintenance/legacy-export')->with('error', 'That export could not be found, or it did not complete successfully.');
        }

        return Inertia::render('Legacy/ExportResult', [
            'exp' => $export, 'files' => (new LegacyExportHistory)->files((int) $export['id']), 'entries' => LegacyExportPackager::entries(),
            'available' => is_file($this->packager()->zipPath($export['export_code'])),
            'zipName' => LegacyExportPackager::zipName($export['period_from'], $export['period_to']), 'keepDays' => self::KEEP_DAYS,
        ]);
    }

    public function download(Request $request, string $code): BinaryFileResponse|RedirectResponse
    {
        $export = $this->completed($code);
        if ($export === null) {
            return redirect('/maintenance/legacy-export')->with('error', 'That export could not be found, or it did not complete successfully.');
        }
        $zip = $this->packager()->zipPath($export['export_code']);
        if (! is_file($zip)) {
            return redirect('/maintenance/legacy-export/result/'.$export['export_code'])->with('error', 'The package is no longer stored on the server. Packages are kept for '.self::KEEP_DAYS.' days. Generate the export again.');
        }
        (new LegacyExportHistory)->markDownloaded((int) $export['id']);
        AuditEntry::record('legacy_export_download', 'legacy_exports', $export['export_code'], null, null, $request->user()->username, 'Downloaded legacy export package '.$export['export_code'].'.', $export['office_id']);

        return response()->download($zip, LegacyExportPackager::zipName($export['period_from'], $export['period_to']), ['Content-Type' => 'application/zip', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function completed(string $code): ?array
    {
        $e = LegacyExportPackager::isValidCode($code) ? (new LegacyExportHistory)->findByCode($code) : null;

        return $e && in_array($e['status'], ['generated', 'downloaded'], true) ? $e : null;
    }

    /** Maps the period's receipts, validates and reconciles them. The preview and the generate step both use it. */
    private function build(string $from, string $to): array
    {
        $svc = new LegacyExportService;
        $db = DB::connection()->getPdo();
        $data = $svc->collect($db, $from, $to);
        $orrec = $ordet = $members = $truncs = [];
        foreach ($data['headers'] as $h) {
            $m = $svc->mapHeader($h);
            $orrec[] = $m['row'];
            $truncs = array_merge($truncs, $m['truncations']);
            $members[] = ['or_no' => $h['or_no'], 'id' => (int) $h['id']];
            foreach ($data['items'][(int) $h['id']] ?? [] as $it) {
                $d = $svc->mapItem($it, $h);
                $ordet[] = $d['row'];
                $truncs = array_merge($truncs, $d['truncations']);
            }
        }
        $validation = $svc->validate($orrec, $ordet);
        $classified = $svc->classifyTruncations($truncs);
        foreach ($classified['blocking'] as $t) {
            $validation['errors'][] = sprintf('OR %s: the %s value "%s" is longer than the legacy system allows (%d characters). It cannot be shortened because it identifies the receipt. Correct it in URRS, then preview again.', $t['or_no'], $t['field'], $t['original'], $t['width']);
        }
        $validation['passed'] = $validation['errors'] === [];
        $source = $svc->sourceTotals($db, $from, $to);
        $recon = $svc->reconciliationTable($source, $orrec, $ordet);
        $totals = $svc->reconcile($source['total'], $orrec, $ordet);
        $summary = [
            'from' => $from, 'to' => $to, 'orrec_count' => count($orrec), 'ordet_count' => count($ordet), 'total' => $totals['dbf_total'],
            'reconciliation' => $recon, 'validation' => $validation, 'truncations' => $truncs,
            'truncations_blocking' => $classified['blocking'], 'truncations_acceptable' => $classified['acceptable'],
            'prior' => (new LegacyExportHistory)->priorExports($from, $to, array_column($members, 'or_no')),
            'fingerprint' => $svc->previewFingerprint($from, $to, $orrec, $ordet, $truncs),
        ];
        $summary['exportable'] = $svc->isExportable($validation, ['passed' => $recon['passed'] && $totals['passed']], count($orrec));

        return compact('orrec', 'ordet', 'members', 'summary');
    }
}
