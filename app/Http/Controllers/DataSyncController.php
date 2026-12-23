<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Services\DataSync;
use App\Support\OfficeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Data Sync: take receipts, deposits and remarks to another office as a CSV, and add another office's. */
class DataSyncController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Sync/Index', ['result' => session('result')]);
    }

    public function export(Request $request): StreamedResponse|RedirectResponse
    {
        $from = DataSync::validDate($request->query('date_from'));
        $to = DataSync::validDate($request->query('date_to'));
        $svc = new DataSync;
        $headers = $svc->headers($from, $to);
        if (! $headers) {
            return redirect('/sync')->with('error', 'No records found for the selected date range.');
        }
        AuditEntry::record('sync_export', 'or_headers', null, null, ['date_from' => $from, 'date_to' => $to, 'receipts' => count($headers)], $request->user()->username, null, OfficeScope::filterId());

        return response()->streamDownload(function () use ($svc, $headers, $from, $to) {
            $out = fopen('php://output', 'w');
            $svc->write($out, $headers, $from, $to);
            fclose($out);
        }, 'urrs_export_'.date('Ymd_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['csv_file' => ['required', 'file']], ['csv_file.required' => 'No file uploaded or upload error. Please try again.']);
        $file = $request->file('csv_file');
        if (! str_ends_with(strtolower($file->getClientOriginalName()), '.csv')) {
            return back()->with('error', 'Only .csv files are accepted.');
        }
        $h = fopen($file->getRealPath(), 'r');
        if (fread($h, 3) !== "\xEF\xBB\xBF") {
            rewind($h);
        }
        set_time_limit(0);
        try {
            $res = (new DataSync)->import($h);
        } catch (Throwable $e) {
            Log::error('Data sync import failed: '.$e->getMessage());

            return back()->with('error', 'Import failed and was rolled back. Nothing was added.');
        } finally {
            fclose($h);
        }
        AuditEntry::record('import', 'or_headers', null, null, [
            'file' => $file->getClientOriginalName(), 'imported' => $res['imported'], 'skipped' => $res['skipped'], 'deposits_imported' => $res['depositsImported'],
            'deposits_skipped' => $res['depositsSkipped'], 'remarks_imported' => $res['remarksImported'], 'remarks_skipped' => $res['remarksSkipped'], 'errors' => count($res['errors']),
        ], $request->user()->username);

        // Which receipts came from the file and not from this office's own Issue OR; in parts, because one entry holds only so much.
        foreach (array_chunk($res['added'], 1000) as $numbers) {
            AuditEntry::record('import', 'or_headers', null, null, ['file' => $file->getClientOriginalName(), 'or_numbers' => implode(', ', $numbers)], $request->user()->username, 'Receipts added by Data Sync');
        }
        unset($res['added']);

        return redirect('/sync')->with('result', $res);
    }
}
