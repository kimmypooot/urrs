<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The audit log: who did what and when, newest first. */
class AuditLogController extends Controller
{
    private const PAGE_SIZES = [25, 50, 100];

    public function index(Request $request): Response
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'event_type' => ['nullable', 'string', 'max:30'],
            'office' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'in:'.implode(',', self::PAGE_SIZES)],
        ]);

        $namesOffice = AuditEntry::namesOffice();

        $logs = DB::table('audit_log')
            ->when($namesOffice, fn ($q) => $q->select('audit_log.*')->selectSub(DB::table('offices')->whereColumn('offices.id', 'audit_log.office_id')->select('office_name'), 'office_name'))
            ->when($namesOffice ? ($f['office'] ?? null) : null, fn ($q, $id) => $q->where('office_id', $id))
            ->when($f['search'] ?? null, function ($q, $s) {
                $like = '%'.addcslashes($s, '\\%_').'%';
                $q->where(fn ($w) => $w->where('username', 'like', $like)->orWhere('record_key', 'like', $like)->orWhere('notes', 'like', $like));
            })
            ->when($f['event_type'] ?? null, fn ($q, $e) => $q->where('event_type', $e))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($f['per_page'] ?? self::PAGE_SIZES[0])->withQueryString();

        return Inertia::render('Audit/Index', [
            'logs' => $logs,
            'filters' => ['search' => $f['search'] ?? '', 'event_type' => $f['event_type'] ?? '', 'office' => (int) ($f['office'] ?? 0) ?: '', 'from' => $f['from'] ?? '', 'to' => $f['to'] ?? ''],
            'offices' => $namesOffice ? DB::table('offices')->orderBy('office_name')->get(['id', 'office_name']) : [],
            'events' => DB::table('audit_log')->distinct()->orderBy('event_type')->pluck('event_type'),
        ]);
    }
}
