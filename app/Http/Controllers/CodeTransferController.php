<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Services\DataSync;
use App\Support\OrDescription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Transfer Codes & Fees: the account codes and preset fees as a CSV, to set up another installation.
 * Importing merges: a code or fee that exists is updated, a new one is added, nothing is deleted.
 * (User export/import is gone: users and roles come from IMIS.)
 */
class CodeTransferController extends Controller
{
    private const FLAGS = ['need_payee', 'with_legal_research', 'with_photo_capture', 'allow_multiple_copies'];

    public function index(): Response
    {
        return Inertia::render('Sync/Transfer', [
            'counts' => ['account_codes' => DB::table('account_codes')->count(), 'preset_fees' => DB::table('preset_fees')->count()],
            'result' => session('result'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        AuditEntry::record('export', 'account_codes', null, null, null, $request->user()->username, 'Exported codes and fees');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            DataSync::put($out, ['##SECTION', 'account_codes', 'v1']);
            DataSync::put($out, ['fund_no', 'code', 'nature']);
            foreach (DB::table('account_codes')->orderBy('fund_no')->orderBy('code')->get(['fund_no', 'code', 'nature']) as $c) {
                DataSync::put($out, [$c->fund_no, $c->code, $c->nature]);
            }
            DataSync::put($out, ['##SECTION', 'preset_fees', 'v1']);
            DataSync::put($out, ['fund_no', 'code', 'shrt_desc', 'amount', ...self::FLAGS, 'or_description']);
            foreach (DB::table('preset_fees')->orderBy('fund_no')->orderBy('code')->get() as $f) {
                DataSync::put($out, [$f->fund_no, $f->code, $f->shrt_desc, $f->amount, ...array_map(fn ($k) => (int) $f->{$k}, self::FLAGS), $f->or_description ?? '']);
            }
            fclose($out);
        }, 'urrs_codes_fees_'.date('Ymd_His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['csv_codes' => ['required', 'file'], 'confirm' => ['required']], ['confirm.required' => 'Type MERGE to proceed.', 'csv_codes.required' => 'No file uploaded or upload error.']);
        if (trim((string) $request->input('confirm')) !== 'MERGE') {
            return back()->withErrors(['confirm' => 'Confirmation phrase did not match. Type MERGE to proceed.']);
        }
        $file = $request->file('csv_codes');
        if (! str_ends_with(strtolower($file->getClientOriginalName()), '.csv')) {
            return back()->with('error', 'Only .csv files are accepted.');
        }
        $h = fopen($file->getRealPath(), 'r');
        if (fread($h, 3) !== "\xEF\xBB\xBF") {
            rewind($h);
        }
        $funds = array_flip(DB::table('funds')->pluck('fund_no')->all());
        $codes = $fees = $errors = [];
        foreach (DataSync::rows($h) as [$section, $line, $r]) {
            if (! in_array($section, ['account_codes', 'preset_fees'], true)) {
                continue;
            }
            $r += ['fund_no' => '', 'code' => ''];
            if ($r['fund_no'] === '' || $r['code'] === '') {
                $errors[] = "Line {$line}: {$section} row missing fund_no or code.";
            } elseif (! isset($funds[$r['fund_no']])) {
                $errors[] = "Line {$line}: unknown fund '{$r['fund_no']}'.";
            } elseif ($section === 'preset_fees' && ! is_numeric($r['amount'] ?? '')) {
                $errors[] = "Line {$line}: preset fee amount '".($r['amount'] ?? '')."' is not numeric.";
            } elseif ($section === 'preset_fees' && mb_strlen(OrDescription::normalize($r['or_description'] ?? '')) > OrDescription::maxDefault($r['code'])) {
                $errors[] = "Line {$line}: the OR description is longer than ".OrDescription::maxDefault($r['code']).' characters.';
            } else {
                ${$section === 'account_codes' ? 'codes' : 'fees'}[] = $r;
            }
        }
        fclose($h);
        if ($errors) {
            return back()->with('result', ['ok' => false, 'errors' => $errors]);
        }

        $n = ['codesInserted' => 0, 'codesUpdated' => 0, 'feesInserted' => 0, 'feesUpdated' => 0];
        $before = ['codes' => DB::table('account_codes')->count(), 'fees' => DB::table('preset_fees')->count()];
        try {
            DB::transaction(function () use ($codes, $fees, &$n, &$errors) {
                foreach ($codes as $r) {
                    $q = DB::table('account_codes')->where(['fund_no' => $r['fund_no'], 'code' => $r['code']]);
                    if ($q->exists()) {
                        $q->update(['nature' => $r['nature'] ?? '']);
                        $n['codesUpdated']++;
                    } else {
                        DB::table('account_codes')->insert(['fund_no' => $r['fund_no'], 'code' => $r['code'], 'nature' => $r['nature'] ?? '']);
                        $n['codesInserted']++;
                    }
                }
                foreach ($fees as $r) {
                    if (! DB::table('account_codes')->where(['fund_no' => $r['fund_no'], 'code' => $r['code']])->exists()) {
                        $errors[] = "Preset fee {$r['fund_no']}/{$r['code']} skipped — no matching account code exists.";

                        continue;
                    }
                    // A flag the file does not carry keeps its value on update and starts at 0 on insert.
                    $vals = ['shrt_desc' => $r['shrt_desc'] ?? '', 'amount' => (float) $r['amount']];
                    foreach (self::FLAGS as $k) {
                        isset($r[$k]) && $r[$k] !== '' && $vals[$k] = (int) $r[$k];
                    }
                    // So does the default OR description: files from before it existed do not have the column.
                    if (($text = OrDescription::normalize($r['or_description'] ?? '')) !== '') {
                        $vals['or_description'] = $text;
                    }
                    $q = DB::table('preset_fees')->where(['fund_no' => $r['fund_no'], 'code' => $r['code']]);
                    if ($q->exists()) {
                        $q->update($vals);
                        $n['feesUpdated']++;
                    } else {
                        DB::table('preset_fees')->insert($vals + ['fund_no' => $r['fund_no'], 'code' => $r['code']]);
                        $n['feesInserted']++;
                    }
                }
            });
        } catch (Throwable $e) {
            Log::error('Codes/fees import failed: '.$e->getMessage());

            return back()->with('result', ['ok' => false, 'errors' => ['Import failed and was rolled back. Nothing was changed.']]);
        }
        AuditEntry::record('import', 'account_codes', null, $before, $n + ['after' => ['codes' => DB::table('account_codes')->count(), 'fees' => DB::table('preset_fees')->count()]], $request->user()->username);

        return back()->with('result', ['ok' => true, 'errors' => $errors] + $n);
    }
}
