<?php

namespace App\Http\Controllers;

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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'in:'.implode(',', self::PAGE_SIZES)],
        ]);

        $logs = DB::table('audit_log')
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
            'filters' => ['search' => $f['search'] ?? '', 'event_type' => $f['event_type'] ?? '', 'from' => $f['from'] ?? '', 'to' => $f['to'] ?? ''],
            'events' => DB::table('audit_log')->distinct()->orderBy('event_type')->pluck('event_type'),
        ]);
    }
}
