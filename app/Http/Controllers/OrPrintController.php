<?php

namespace App\Http\Controllers;

use App\Exceptions\OrPrintRefused;
use App\Models\OrHeader;
use App\Services\Lx300Printer;
use App\Services\OrPrints;
use App\Support\OrEscp;
use App\Support\OrPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * The verified print flow. Every step selects the receipt by its database id,
 * never by "the latest" or by OR number:
 *   1. GET  /or/{or}/print-check    the saved record and its print history, fresh
 *   2.      the page shows a preview (or the "printed before" warning)
 *   3. POST /or/{or}/print-request  re-verifies the record and the OR number the
 *                                   person saw, records the request, returns the document URL
 *   4. GET  /or/{or}/pdf?pr=<id>    the document; checks the request belongs to this receipt, user and output
 *      GET  /or/{or}/escp?pr=<id>   sends the job to the LX-300 and reports back on the receipt page
 */
class OrPrintController extends Controller
{
    public function check(OrHeader $or): JsonResponse
    {
        if ($refusal = $this->unprintable($or)) {
            return $this->json($refusal[1], $refusal[0]);
        }

        return $this->json([
            'ok' => true,
            'id' => $or->id,
            'or_no' => $or->or_no,
            'or_date' => $or->or_date->format('M j, Y'),
            'payor' => $or->payor,
            'total' => '₱ '.number_format((float) $or->total, 2),
            'fund' => trim("{$or->fund_no} – {$or->fund_desc}", ' –'),
            'cancelled' => $or->is_cancelled,
            'history' => OrPrints::summary($or),
            // Read on every check, so a change in Settings applies to the very next Print.
            'confirm_before_print' => OrPrints::confirmBeforePrint($or->office_id),
        ]);
    }

    public function request(Request $request, OrHeader $or): JsonResponse
    {
        if ($refusal = $this->unprintable($or)) {
            return $this->json($refusal[1], $refusal[0]);
        }

        $in = validator($request->all(), [
            'expected_or_no' => ['required', 'string', 'max:10'],
            'request_uid' => ['required', 'regex:/^[a-f0-9]{32}$/'],
            'output' => ['required', 'in:'.implode(',', OrPrints::OUTPUTS)],
            'confirm_reprint' => ['nullable', 'boolean'],
        ]);
        if ($in->fails()) {
            return $this->json(['ok' => false, 'reason' => 'invalid', 'message' => 'The print request was incomplete. Reload the page, then print again. Nothing was printed.'], 422);
        }
        $in = $in->validated();

        try {
            $r = OrPrints::begin($or->id, $in['expected_or_no'], strtolower($in['request_uid']), $in['output'], $request->user()->username, (bool) ($in['confirm_reprint'] ?? false), $request->ip());
        } catch (OrPrintRefused $e) {
            Log::info("OR print refused id={$or->id} reason={$e->reason}");

            return $this->json(['ok' => false, 'reason' => $e->reason, 'message' => $e->getMessage(), 'id' => $or->id, 'or_no' => $or->or_no]
                + ($e->reason === 'needs_confirmation' ? ['history' => $e->history] : []), $e->reason === 'not_found' ? 404 : 409);
        }

        return $this->json([
            'ok' => true,
            'id' => $or->id,
            'or_no' => $r['row']->or_no,
            'action' => $r['row']->action,
            'repeated' => ! $r['created'],
            'url' => route($in['output'] === 'escp' ? 'or.print.escp' : 'or.print.pdf', $or, false).'?pr='.$r['row']->request_uid,
        ]);
    }

    public function pdf(Request $request, OrHeader $or): Response|RedirectResponse
    {
        if ($refusal = $this->unprintable($or)) {
            return to_route('or.show', $or)->with('error', $refusal[1]['message']);
        }

        // With ?pr= the document belongs to a recorded request. Without it the PDF still opens: a view, not a recorded print.
        $print = null;
        if ($request->has('pr')) {
            $print = OrPrints::forDocument($or, strtolower((string) $request->query('pr')), 'pdf', $request->user()->username);
            if (is_string($print)) {
                return to_route('or.show', $or)->with('error', $print);
            }
        }

        try {
            $pdf = OrPdf::render($or);
        } catch (\Throwable $e) {
            $print && OrPrints::markFailed($print, 'pdf_generation');
            report($e); // the detail stays in the log, never in the browser

            return response('Unable to generate the PDF. Please contact the system administrator.', 500);
        }
        $print && OrPrints::markSent($print);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->has('download') ? 'attachment' : 'inline').'; filename="OR_'.preg_replace('/[^A-Za-z0-9_-]/', '_', $or->or_no).'_'.now()->format('Ymd').'.pdf"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private, max-age=0',
        ]);
    }

    public function escp(Request $request, OrHeader $or): RedirectResponse
    {
        if ($refusal = $this->unprintable($or)) {
            return to_route('or.show', $or)->with('error', $refusal[1]['message']);
        }

        // This URL sends a job to a printer, so it needs a confirmed, unused request. Without one (an old link,
        // a bookmark, a reload) nothing is sent: a GET must never print again silently.
        if (! $request->has('pr')) {
            return to_route('or.show', $or)->with('error', 'Use Print, then LX-300 on the receipt: nothing was sent to the printer.');
        }
        $print = OrPrints::forDocument($or, strtolower((string) $request->query('pr')), 'escp', $request->user()->username);
        if (is_string($print)) {
            return to_route('or.show', $or)->with('error', $print);
        }
        if ($print->status !== 'initiated') {
            return to_route('or.show', $or)->with('error', "This LX-300 print request for OR No. {$or->or_no} was already processed, so it was not sent again. To print another copy, use Print, then LX-300 on the receipt.");
        }
        if ($print->requested_at->lt(now()->subSeconds(OrPrints::EXPIRES_AFTER_SECONDS))) {
            OrPrints::markFailed($print, 'request_expired');

            return to_route('or.show', $or)->with('error', "This LX-300 print request for OR No. {$or->or_no} is more than 10 minutes old, so it was not sent. Use Print, then LX-300 on the receipt again.");
        }

        $failure = Lx300Printer::send(OrEscp::render($or), $or->or_no, $or->office_id);
        if ($failure === null) {
            OrPrints::markSent($print);

            return to_route('or.show', $or)->with('status', "OR No. {$or->or_no} was sent to the LX-300 print queue. Check the printed receipt: the system cannot confirm what the printer produced.");
        }

        OrPrints::markFailed($print, $failure);

        return to_route('or.show', $or)->with('error', $failure === 'printer_setting'
            ? "Nothing was sent to the LX-300 for OR No. {$or->or_no}. The office that issued it has no usable printer set. The printer setting must be the printer's shared path, such as \\\\localhost\\LX300 (or a printer port such as LPT1). Ask the administrator to correct it in Settings."
            : "OR No. {$or->or_no} could not be sent to the LX-300 (the details are in the system log). Check that the printer is on and shared, and the printer name in Settings.");
    }

    /**
     * Why this receipt cannot be printed, as [status, reply], or null when it can.
     * An imported receipt is history: printing it would put an old OR number on today's paper form.
     *
     * @return array{0:int,1:array<string,mixed>}|null
     */
    private function unprintable(OrHeader $or): ?array
    {
        if ($or->legacyImport) {
            return [403, ['ok' => false, 'reason' => 'imported', 'message' => 'This receipt was imported from the legacy OR system. Imported receipts are read-only: they cannot be edited, cancelled, deleted or printed in URRS. Nothing was changed.']];
        }
        if ($or->is_deleted) {
            return [409, ['ok' => false, 'reason' => 'deleted', 'message' => "OR No. {$or->or_no} is deleted and cannot be printed."]];
        }

        return null;
    }

    /** Receipt data is never kept by the browser or a proxy, so Back or a cache cannot show or print a stale copy. */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store, private']);
    }
}
