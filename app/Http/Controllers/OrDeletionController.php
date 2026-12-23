<?php

namespace App\Http\Controllers;

use App\Exceptions\OrRefused;
use App\Services\OrDeletions;
use App\Support\OfficeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Deleted receipts, kept viewable for audit, and the deletions that wait for a bonded officer. */
class OrDeletionController extends Controller
{
    private const PAGE_SIZES = [25, 50, 100];

    public function index(Request $request): Response
    {
        $f = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'in:'.implode(',', self::PAGE_SIZES)]]);
        $offices = DB::table('offices')->pluck('office_name', 'id');

        // Waiting ones first, then the latest rejections: an approved one is among the deleted receipts.
        $requests = OrDeletions::ready()
            ? OfficeScope::table('or_deletion_requests')->whereIn('status', ['pending', 'rejected'])->orderByRaw("status = 'pending' DESC")->orderByDesc('id')->limit(50)->get()
            : collect();

        $deleted = OfficeScope::table('audit_log')->where('event_type', 'or_delete')
            ->when($f['search'] ?? null, function ($q, $s) {
                $like = '%'.addcslashes($s, '\\%_').'%';
                $q->where(fn ($w) => $w->where('record_key', 'like', $like)->orWhere('username', 'like', $like)->orWhere('old_value', 'like', $like));
            })
            ->orderByDesc('id')->paginate($f['per_page'] ?? self::PAGE_SIZES[0])->withQueryString()
            ->through(function ($e) use ($offices) {
                $why = json_decode((string) $e->new_value, true) ?? [];

                return [
                    'id' => $e->id, 'or_no' => $e->record_key, 'office' => $offices[$e->office_id ?? 0] ?? null, 'deleted_at' => $e->created_at,
                    'receipt' => json_decode((string) $e->old_value, true) ?? [], 'reason' => $why['reason'] ?? null,
                    'requested_by' => $why['requested_by'] ?? $e->username, 'approved_by' => $why['approved_by'] ?? null, 'self_approved' => $why['self_approved'] ?? false, 'remarks' => $why['remarks'] ?? null,
                ];
            });

        return Inertia::render('Or/Deleted', [
            'requests' => $requests->map(fn ($r) => [
                'id' => $r->id, 'or_no' => $r->or_no, 'office' => $offices[$r->office_id] ?? null, 'receipt' => json_decode($r->receipt, true),
                'reason' => $r->reason, 'requested_by' => $r->requested_by, 'requested_at' => $r->requested_at,
                'status' => $r->status, 'decided_by' => $r->decided_by, 'remarks' => $r->remarks,
                'own' => $r->requested_by === $request->user()->username,
                'refusal' => $r->status === 'pending' ? OrDeletions::refusal($request->user(), $r) : null,
            ])->all(),
            'deleted' => $deleted,
            'filters' => ['search' => $f['search'] ?? ''],
        ]);
    }

    public function approve(Request $request, OrDeletions $deletions, int $id): RedirectResponse
    {
        return $this->decide($request, $deletions, $id, true);
    }

    public function reject(Request $request, OrDeletions $deletions, int $id): RedirectResponse
    {
        return $this->decide($request, $deletions, $id, false);
    }

    private function decide(Request $request, OrDeletions $deletions, int $id, bool $approve): RedirectResponse
    {
        $remarks = $request->validate(['reason' => ['required', 'string', 'max:255']], attributes: ['reason' => 'remarks'])['reason'];

        try {
            $orNo = $deletions->decide($id, $approve, $remarks, $request->user());
        } catch (OrRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $approve ? "OR #{$orNo} deleted. Its number can be issued again when its range is activated." : "The deletion of OR #{$orNo} was rejected. The receipt stays.");
    }
}
