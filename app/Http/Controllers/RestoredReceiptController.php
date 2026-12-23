<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Services\LostReceipts;
use App\Support\OfficeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** What a database restore undid, for each office to put right. */
class RestoredReceiptController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Or/Restored', [
            'receipts' => LostReceipts::ready()
                ? LostReceipts::shown()->leftJoin('offices as o', 'o.id', '=', 'l.office_id')->orderByRaw("FIELD(l.kind, 'missing', 'changed', 'deleted')")->orderBy('l.or_no')->limit(1000)
                    ->get(['l.id', 'l.kind', 'l.or_no', 'l.or_date', 'l.payor', 'l.fund_no', 'l.total', 'l.is_cancelled', 'l.created_by', 'l.restored_from', 'l.restored_at', 'o.office_name as office'])
                : [],
        ]);
    }

    public function done(Request $request, int $id): RedirectResponse
    {
        abort_unless(LostReceipts::ready(), 404);
        $row = OfficeScope::table('restore_receipts')->where('id', $id)->first() ?? abort(404);
        if ($row->kind === LostReceipts::MISSING) {
            return back()->with('error', "OR {$row->or_no} leaves this list when the receipt is entered again. Nothing was changed.");
        }

        $by = $request->user()->username;
        if (DB::table('restore_receipts')->where('id', $id)->whereNull('done_at')->update(['done_by' => $by, 'done_at' => now()])) {
            AuditEntry::record('restore_receipt_done', 'restore_receipts', $row->or_no, null, ['kind' => $row->kind, 'restored_from' => $row->restored_from], $by, null, $row->office_id);
        }

        return back()->with('status', "OR {$row->or_no} is marked as put right.");
    }
}
