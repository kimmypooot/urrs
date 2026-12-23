<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Support\Legacy\AuditService;
use App\Support\Legacy\DbfReader;
use App\Support\Legacy\LegacyCutoff;
use App\Support\Legacy\LegacyImportArchive;
use App\Support\Legacy\LegacyImportRollback;
use App\Support\Legacy\LegacyImportRules;
use App\Support\Legacy\LegacyImportService;
use App\Support\Legacy\PhpZip;
use App\Support\OfficeScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Legacy Data Import: receipts from the old OR system's DBF files, brought into URRS as read-only history.
 * A guided batch: upload, choose folder, map funds, validate (a preview), decide, import, reconcile, and undo.
 */
class LegacyImportController extends Controller
{
    private const PAGE = 50;

    private function pdo(): PDO
    {
        return DB::connection()->getPdo();
    }

    private function svc(): LegacyImportService
    {
        return new LegacyImportService($this->pdo());
    }

    private function rb(): LegacyImportRollback
    {
        return new LegacyImportRollback($this->pdo());
    }

    private function by(Request $r): string
    {
        return $r->user()->username;
    }

    private function batch(string $id): array
    {
        $b = $this->svc()->find((int) $id) ?? abort(404, 'That import batch was not found.');
        // Whoever works on it, what it checks and saves is its own office's: an administrator may belong to another.
        if ($b['office_id'] !== null) {
            OfficeScope::actAs((int) $b['office_id']);
        }

        return $b;
    }

    /** Runs one wizard action on a batch, then returns to its page with the outcome. */
    private function act(string $id, callable $fn): RedirectResponse
    {
        $b = $this->batch($id);
        set_time_limit(0);
        try {
            $r = $fn($b);
            $back = redirect('/maintenance/legacy-import/'.(int) $id);

            return is_array($r) ? $back->with($r[0] === 'danger' ? 'error' : 'status', $r[1]) : $back->with('status', $r);
        } catch (InvalidArgumentException $e) {
            return redirect('/maintenance/legacy-import/'.(int) $id)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Legacy import: '.$e->getMessage());

            return redirect('/maintenance/legacy-import/'.(int) $id)->with('error', 'The step could not be completed because of a system problem. Nothing was imported. Details are in the log.');
        }
    }

    private function constants(): array
    {
        return [
            'reasons' => LegacyImportRules::REASONS, 'guide' => LegacyImportRules::GUIDE, 'notes' => LegacyImportRules::NOTES,
            'unclassified' => LegacyImportRules::UNCLASSIFIED_CODE, 'suggestions' => array_map([LegacyImportRules::class, 'suggestion'], array_combine(array_keys(LegacyImportRules::REASONS), array_keys(LegacyImportRules::REASONS))), 'auditLabels' => LegacyImportService::AUDIT_LABELS,
            'rollbackLabels' => LegacyImportService::ROLLBACK_LABELS, 'statusLabels' => LegacyImportService::STATUS_LABELS,
            'fundSkip' => LegacyImportService::FUND_SKIP, 'backupHours' => (int) LegacyImportArchive::limits()['backup_max_hours'],
        ];
    }

    /** The pages open to anyone who may import or undo. */
    private function viewing(Request $request): void
    {
        abort_unless($request->user()->canAny(['legacy.import', 'legacy.undo', 'legacy.undo-all']), 403);
    }

    public function index(Request $request): Response
    {
        $this->viewing($request);
        $svc = $this->svc();
        $ready = LegacyImportService::ready($this->pdo());
        if ($ready) {
            try {
                $svc->cleanup();
            } catch (Throwable $e) {
                Log::error('Legacy import cleanup: '.$e->getMessage());
            }
        }
        $f = [];
        foreach (['from', 'to', 'user', 'status', 'file', 'rollback'] as $k) {
            $f[$k] = (string) $request->query($k, '');
        }
        $f['sort'] = (string) $request->query('sort', 'new');
        $page = max(1, (int) $request->query('page', 1));
        $apage = max(1, (int) $request->query('apage', 1));
        $hist = $ready ? $svc->history($f, $page) : ['rows' => [], 'total' => 0];
        $audit = $ready ? $svc->auditTrail($apage) : ['rows' => [], 'total' => 0];
        $rbReady = $ready && LegacyImportRollback::ready($this->pdo());

        return Inertia::render('Legacy/Import', $this->constants() + [
            'ready' => $ready, 'rbReady' => $rbReady, 'filters' => $f, 'page' => $page, 'pages' => max(1, (int) ceil($hist['total'] / 25)), 'total' => $hist['total'],
            'batches' => $hist['rows'], 'users' => $ready ? $svc->historyUsers() : [], 'audit' => $audit['rows'], 'apage' => $apage, 'apages' => max(1, (int) ceil($audit['total'] / 20)),
            'job' => $rbReady ? $this->rb()->runningJob() : null,
            'maxUpload' => LegacyImportArchive::mb(LegacyImportArchive::maxUpload()), 'cutoff' => LegacyCutoff::get(), 'zipOk' => PhpZip::available(),
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $this->viewing($request);
        $b = $this->batch($id);
        $svc = $this->svc();
        $id = (int) $b['id'];
        $staged = $b['status'] === 'staged';
        $review = $staged ? $svc->reviewState($id) : null;
        $decision = (string) $request->query('decision', $review && $review['undecided'][0] > 0 ? 'undecided' : '');
        if (! in_array($decision, ['undecided', 'import', 'skip', ''], true)) {
            $decision = '';
        }
        $reason = (string) $request->query('reason', '');
        $rpage = max(1, (int) $request->query('rpage', 1));
        $rrows = [];
        $rcount = 0;
        if ($staged) {
            $rcount = $svc->stagingCount($id, 'review', $reason, $decision);
            $rrows = $svc->stagingRows($id, 'review', $reason, self::PAGE, ($rpage - 1) * self::PAGE, $decision);
        }
        $category = (string) $request->query('category', '');
        $page = max(1, (int) $request->query('page', 1));
        $rows = [];
        $count = 0;
        if (in_array($b['status'], ['staged', 'completed', 'failed', 'importing', 'partially_undone', 'undone'], true) && ! ($staged && ($category === '' || $category === 'review'))) {
            $bReason = $staged ? '' : $reason;
            $count = $svc->stagingCount($id, $category, $bReason);
            $rows = $svc->stagingRows($id, $category, $bReason, self::PAGE, ($page - 1) * self::PAGE);
        }
        $pdo = $this->pdo();
        $rbReady = LegacyImportRollback::ready($pdo);
        $dec = fn (array $r) => ['header' => json_decode($r['header'] ?? '', true) ?: [], 'lines' => json_decode($r['detail_lines'] ?? '', true) ?: []] + $r;

        return Inertia::render('Legacy/Batch', $this->constants() + [
            'b' => $b, 'rows' => array_map($dec, $rows), 'count' => $count, 'page' => $page, 'pages' => max(1, (int) ceil($count / self::PAGE)),
            'category' => $category, 'reason' => $reason, 'decision' => $decision,
            'rrows' => array_map($dec, $rrows), 'rcount' => $rcount, 'rpage' => $rpage, 'rpages' => max(1, (int) ceil($rcount / self::PAGE)),
            'groups' => $staged ? $svc->reviewGroups($id) : [], 'review' => $review, 'backup' => $staged ? LegacyImportService::backupStatus($pdo) : null,
            'canBackup' => $request->user()->can(Permission::Backup->value), 'cutoff' => LegacyCutoff::get(),
            'funds' => $pdo->query('SELECT fund_no, fund_desc FROM funds ORDER BY fund_no')->fetchAll(PDO::FETCH_KEY_PAIR),
            'samples' => in_array($b['status'], ['inspected', 'mapped', 'staged', 'failed'], true) ? $this->samples($b) : [],
            'attempts' => $rbReady ? $this->rb()->attempts($id) : [], 'rbReady' => $rbReady,
            'undoEligibility' => LegacyImportRollback::eligibility($b), 'trail' => $svc->auditTrail(1, 50, $b['batch_code'])['rows'],
            'startDefault' => LegacyImportRules::START_DATE_INITIAL,
        ]);
    }

    /** The first three receipts as URRS reads them, so a wrong folder or code page is seen at once. */
    private function samples(array $b): array
    {
        $out = [];
        try {
            $t = $b['source_files']['tables']['current'] ?? null;
            if (! $t) {
                return [];
            }
            foreach ((new DbfReader($this->svc()->dir($b['batch_code']).'/'.$t['file']))->records() as $rec) {
                if ($rec['deleted']) {
                    continue;
                }
                $out[] = LegacyImportRules::header($rec['raw']);
                if (count($out) >= 3) {
                    break;
                }
            }
        } catch (Throwable $e) {
            Log::error('Legacy import samples: '.$e->getMessage());
        }

        return $out;
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['source' => ['required', 'file']], ['source.required' => 'Choose the ZIP file of the legacy data folder.', 'source.file' => 'The file did not arrive completely. Try again.']);
        if (! LegacyImportService::ready($this->pdo())) {
            return redirect('/maintenance/legacy-import')->with('error', 'Legacy Data Import is not installed on this database.');
        }
        if (OfficeScope::settle() === null) {
            return redirect('/maintenance/legacy-import')->with('error', OfficeScope::missing());
        }
        $f = $request->file('source');
        set_time_limit(0);
        try {
            $r = $this->svc()->create(['name' => $f->getClientOriginalName(), 'tmp_name' => $f->getRealPath(), 'size' => $f->getSize(), 'error' => $f->getError()], $this->by($request));
            $msg = 'Uploaded as batch '.$r['code'].'. Choose the folder that holds the legacy data.';
            if ($r['previous']) {
                $msg .= ' Note: the same file was already imported by batch '.implode(', ', $r['previous']).'.';
            }

            return redirect('/maintenance/legacy-import/'.$r['id'])->with('status', $msg);
        } catch (InvalidArgumentException $e) {
            return redirect('/maintenance/legacy-import')->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Legacy import upload: '.$e->getMessage());

            return redirect('/maintenance/legacy-import')->with('error', 'The upload could not be processed. Nothing was imported.');
        }
    }

    public function folder(Request $request, string $id): RedirectResponse
    {
        return $this->act($id, fn ($b) => $this->svc()->selectFolder($b, (string) $request->input('folder', ''), $this->by($request)) ?: 'The folder was read. Next: check the mapping below.');
    }

    public function mapping(Request $request, string $id): RedirectResponse
    {
        return $this->act($id, fn ($b) => $this->svc()->saveMapping($b, (array) $request->input('fund', []), $request->boolean('confirm'), $this->by($request)) ?: 'Mapping saved. Next: validate and preview (nothing is imported yet).');
    }

    public function validateBatch(Request $request, string $id): RedirectResponse
    {
        return $this->act($id, function ($b) use ($request) {
            $s = $this->svc()->stage($b, $this->by($request), (string) $request->input('start_date', ''));
            if ($s['categories']['eligible'] === 0) {
                return ['warning', 'No eligible receipts were found dated on or after '.date('F j, Y', strtotime($s['start_date'])).'. '
                    .($s['latest_eligible'] !== null ? 'The latest eligible OR date in this source is '.date('F j, Y', strtotime($s['latest_eligible'])).'.' : 'This source has no eligible receipts.')
                    .($s['categories']['review'] ? ' '.number_format($s['categories']['review']).' to review.' : '').' Nothing has been imported.'];
            }

            return sprintf('Validated: %d eligible, %d to review, %d excluded, %d rejected. Nothing has been imported yet. Next: follow "What to do now".',
                $s['categories']['eligible'], $s['categories']['review'], $s['categories']['excluded'], $s['categories']['rejected']);
        });
    }

    public function decide(Request $request, string $id): RedirectResponse
    {
        $b = $this->batch($id);
        $svc = $this->svc();
        $d = (string) $request->input('decision', '');
        $ids = (array) $request->input('ids', []);
        if (preg_match('/^(import|skip|clear):(\d+)$/', (string) $request->input('one', ''), $m)) {
            [$d, $ids] = [$m[1], [(int) $m[2]]];
        }
        $decision = $d === 'import' ? 'import' : ($d === 'skip' ? 'skip' : ($d === 'clear' ? null : 'invalid'));
        $reason = (string) $request->input('reason', '') !== '' ? (string) $request->input('reason') : null;
        $back = '/maintenance/legacy-import/'.(int) $id;
        try {
            if ($decision === 'invalid') {
                throw new InvalidArgumentException('Choose Import or Skip.');
            }
            if ($reason === null && ! array_filter(array_map('intval', $ids))) {
                throw new InvalidArgumentException('No receipt was selected. Tick the receipts first, or use the Import and Skip buttons on each row.');
            }
            $single = $reason === null && count($ids) === 1 ? $svc->stagingRow((int) $b['id'], (int) $ids[0]) : null;
            $n = $svc->decide($b, $decision, $ids, $reason, $this->by($request));
            if ($n === 0) {
                return back()->with('error', $decision === 'import'
                    ? ($single ? 'OR '.$single['or_no'].' can only be skipped: a receipt with this OR number is already in URRS.' : 'Nothing was marked Import: the receipts chosen can only be skipped, because their OR numbers are already in URRS.')
                    : 'No receipt was changed.');
            }
            $verb = $decision === null ? 'undecided again' : 'marked '.ucfirst($decision);
            $left = $svc->reviewState((int) $b['id'])['undecided'][0];
            $msg = ($single ? 'OR '.$single['or_no'].' '.$verb : "{$n} receipt(s) {$verb}").'. ';
            $msg .= $left === 0 ? 'Every receipt to review is decided. Next: confirm and import, at the bottom of the page.' : number_format($left).' still need'.($left === 1 ? 's' : '').' a decision.';

            return back()->with('status', $msg);
        } catch (InvalidArgumentException $e) {
            return redirect($back)->with('error', $e->getMessage());
        }
    }

    public function import(Request $request, string $id): RedirectResponse
    {
        $b = $this->batch($id);
        set_time_limit(0);
        $to = '/maintenance/legacy-import/'.(int) $id;
        try {
            $r = $this->svc()->execute($b, $this->by($request), $request->boolean('confirm'), (string) $request->input('start_date', ''));

            return redirect($to)->with('status', sprintf('Import complete: %d receipts and %d lines (%s) imported and verified; %d skipped.', $r['imported'], $r['lines'], number_format($r['total'], 2), $r['skipped']));
        } catch (InvalidArgumentException $e) {
            return redirect($to)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Legacy import failed: '.$e->getMessage());

            return redirect($to)->with('error', 'The import failed and was rolled back. Nothing was imported. Details are in the log.');
        }
    }

    public function cancel(Request $request, string $id): RedirectResponse
    {
        return $this->act($id, fn ($b) => $this->svc()->cancel($b, $this->by($request)) ?: 'The batch was cancelled and its files deleted. Nothing was imported.');
    }

    public function report(Request $request, string $id): StreamedResponse
    {
        $b = $this->batch($id);
        $kind = $request->query('kind') === 'all' ? 'all' : 'exceptions';
        $s = $this->pdo()->prepare('SELECT * FROM legacy_import_staging WHERE batch_id = ?'.($kind === 'all' ? '' : " AND category <> 'eligible'").' ORDER BY category, or_date, or_no');
        $s->execute([$b['id']]);
        (new AuditService)->log('legacy_import_report', 'legacy_import_batches', $b['batch_code'], null, ['kind' => $kind]);
        // A leading =, +, - or @ would run as a formula in a spreadsheet.
        $safe = fn ($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") ? "'".$v : $v;

        return response()->streamDownload(function () use ($s, $b, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Batch', 'OR No.', 'OR Date', 'Fund', 'Payor', 'Total', 'Lines total', 'Lines', 'Cancelled', 'Category', 'Reasons', 'Notes', 'Decision', 'Outcome', 'Source table', 'Source record']);
            while ($r = $s->fetch(PDO::FETCH_ASSOC)) {
                $h = json_decode($r['header'], true) ?: [];
                $reasons = implode('; ', array_map([LegacyImportRules::class, 'label'], array_filter(explode(',', $r['reasons']))));
                fputcsv($out, [$b['batch_code'], $safe($r['or_no']), $r['or_date'], $safe($r['fund_no']), $safe((string) ($h['payor'] ?? '')),
                    number_format((float) $r['total'], 2, '.', ''), number_format((float) $r['line_total'], 2, '.', ''), $r['line_count'],
                    $r['cancelled'] ? 'yes' : 'no', $r['category'], $safe($reasons), $safe((string) $r['notes']), $r['decision'] ?? '', $r['outcome'] ?? '', $r['source_table'], $r['source_recno']]);
            }
            fclose($out);
        }, $b['batch_code'].'-'.$kind.'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    // ── Undo ────────────────────────────────────────────────────────────────

    public function undoPreview(string $id): Response|RedirectResponse
    {
        $b = $this->batch($id);
        if (! LegacyImportRollback::ready($this->pdo())) {
            return redirect('/maintenance/legacy-import/'.(int) $b['id'])->with('error', 'Undo is not installed on this database. Nothing was changed.');
        }

        return Inertia::render('Legacy/Undo', [
            'b' => $b, 'plan' => $this->rb()->plan($b), 'backup' => LegacyImportService::backupStatus($this->pdo()), 'attempts' => $this->rb()->attempts((int) $b['id']),
            'blocks' => LegacyImportRollback::BLOCKS, 'warnings' => LegacyImportRollback::WARNINGS,
        ]);
    }

    public function undo(Request $request, string $id): RedirectResponse
    {
        $b = $this->batch($id);
        $back = '/maintenance/legacy-import/'.(int) $b['id'];
        set_time_limit(0);
        try {
            if (! $request->boolean('confirm')) {
                throw new InvalidArgumentException('Tick the confirmation first. Nothing was changed.');
            }
            if (trim((string) $request->input('confirm_code', '')) !== $b['batch_code']) {
                throw new InvalidArgumentException('Type the batch code exactly ('.$b['batch_code'].') to undo it. Nothing was changed.');
            }
            $r = $this->rb()->undoBatch((int) $b['id'], $this->by($request), (string) $request->input('plan_hash', ''));
            $text = ['completed' => 'Undone: ', 'partial' => 'Partly undone: ', 'blocked' => 'Not undone: '][$r['status']].$r['message'];

            return redirect($back.'#undo')->with($r['status'] === 'completed' ? 'status' : 'error', $text);
        } catch (InvalidArgumentException $e) {
            return redirect($back.'/undo')->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect($back.'/undo')->with('error', $e instanceof RuntimeException ? $e->getMessage() : 'The undo could not be completed. Nothing was changed.');
        }
    }

    public function undoAllPreview(): Response|RedirectResponse
    {
        $rb = $this->rb();
        if ($j = $rb->runningJob()) {
            return redirect('/maintenance/legacy-import/undo-all/'.(int) $j['id'])->with('error', 'An Undo All is in progress. Continue or stop it before starting another.');
        }

        return Inertia::render('Legacy/UndoAll', ['all' => $rb->planAll(), 'backup' => LegacyImportService::backupStatus($this->pdo()), 'phrase' => LegacyImportRollback::PHRASE_ALL]);
    }

    public function undoAllStart(Request $request): RedirectResponse
    {
        try {
            if (! $request->boolean('confirm')) {
                throw new InvalidArgumentException('Tick the confirmation first. Nothing was changed.');
            }
            $jid = $this->rb()->startJob($this->by($request), (string) $request->input('plan_hash', ''), (string) $request->input('phrase', ''));

            return redirect('/maintenance/legacy-import/undo-all/'.$jid);
        } catch (InvalidArgumentException $e) {
            return redirect('/maintenance/legacy-import/undo-all')->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Undo All start: '.$e->getMessage());

            return redirect('/maintenance/legacy-import/undo-all')->with('error', 'Undo All could not be started. Nothing was changed.');
        }
    }

    public function undoAllJob(string $job): Response|RedirectResponse
    {
        $j = $this->rb()->job((int) $job);

        return $j ? Inertia::render('Legacy/UndoJob', ['j' => $j]) : redirect('/maintenance/legacy-import')->with('error', 'That Undo All job was not found.');
    }

    /** One step of the job, called repeatedly by the page; each step undoes one batch. */
    public function undoAllStep(Request $request, string $job): JsonResponse
    {
        set_time_limit(0);
        try {
            return response()->json(['ok' => true] + $this->rb()->step((int) $job, $this->by($request)));
        } catch (Throwable $e) {
            $msg = $e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : 'The step could not be completed.';
            if (! $e instanceof InvalidArgumentException) {
                Log::error('Legacy Undo All step: '.$e->getMessage());
            }

            return response()->json(['ok' => false, 'error' => $msg.' The job is kept: you can continue it.'], 409);
        }
    }

    public function undoAllStop(Request $request, string $job): RedirectResponse
    {
        try {
            $this->rb()->stopJob((int) $job, $this->by($request));

            return back()->with('status', 'Undo All was stopped. The batches already undone stay undone; the others were not touched.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
