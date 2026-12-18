<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Support\OfficeScope;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * LegacyImportRollback — undo a legacy import batch, or all of them (v2.42.0).
 *
 * What an import created is known exactly from its manifest
 * (legacy_import_manifest: the or_headers id of every receipt, with a hash
 * of the receipt and its lines as imported; legacy_import_manifest_lines:
 * the or_items id of every line). Nothing is ever found by OR number, date,
 * file name or user.
 *
 * The importer only inserts. It never updates an existing record, so undo
 * only removes what an import inserted; there are no earlier values to
 * restore. A receipt is removed only when all of these hold:
 *   - it is still marked as imported by this batch (legacy_import_records);
 *   - it and its lines are exactly as imported (same hash);
 *   - it has no line that was not imported, and no imported line is gone;
 *   - it has no participant names (they would be deleted with it by the
 *     ON DELETE CASCADE of or_payees) and no print history.
 * Any other receipt is kept and reported, with the reason ("blocked").
 *
 * One batch is undone in ONE database transaction under the import lock:
 * every receipt that may be removed is removed, or none is. The plan shown in
 * the preview is computed again inside that transaction; if it differs in any
 * way, nothing is changed. A verified backup from the last 24 hours is
 * required. OR number ranges, recycled numbers and settings are never
 * touched. The manifest, the attempts and the audit log are never deleted.
 *
 * Undo All works batch by batch, newest import first, one transaction per
 * batch, as a job (legacy_import_undo_jobs) that survives a closed browser:
 * it can be continued or stopped, and reports each batch separately.
 */
final class LegacyImportRollback
{
    public const PERM_GROUP = 'misc';

    public const PERM_UNDO = 7;      // Undo a legacy import

    public const PERM_UNDO_ALL = 8;      // Undo all legacy imports

    public const PHRASE_ALL = 'UNDO ALL LEGACY IMPORTS';

    private const JOB_LOCK = 'urrs_legacy_undo_all';

    /**
     * The receipt and its lines, as one SHA-256. The same expression is in
     * database/csc_or_legacy_import_rollback.sql (baseline of v2.41.0 imports).
     * Needs group_concat_max_len raised for receipts with many lines.
     */
    public const HASH_SQL = "SHA2(CONCAT_WS('|', h.id, h.or_no, h.or_date, h.agency, h.payor, h.fund_no, h.fund_desc, h.total, h.trans_type,
        IFNULL(h.chk_bank, ''), IFNULL(h.chk_no, ''), IFNULL(h.chk_date, ''), IFNULL(h.mo_no, ''), IFNULL(h.mo_date, ''),
        IFNULL(h.lddap_no, ''), IFNULL(h.lddap_date, ''), IFNULL(h.eft_ref_no, ''), IFNULL(h.eft_date, ''), h.col_off, h.is_cancelled, h.is_deleted,
        IFNULL((SELECT GROUP_CONCAT(CONCAT_WS('~', i.id, i.or_no, i.or_date, i.fund_no, i.code, i.nature, IFNULL(i.descript, ''), i.amount, i.is_cancelled, i.is_deleted)
                  ORDER BY i.id SEPARATOR '^') FROM or_items i WHERE i.header_id = h.id), '')), 256)";

    /** Why a receipt is kept by an undo. */
    public const BLOCKS = [
        'not_marked' => 'It is no longer marked as imported by this batch',
        'modified' => 'It was changed after the import (the receipt or its lines differ from what was imported)',
        'extra_lines' => 'It has a line that was not part of the import',
        'lines_missing' => 'A line that was imported with it is gone',
        'participants' => 'Participant names were added to it after the import (removing it would delete them too)',
        'printed' => 'It has print history',
    ];

    /** Things to know before undoing, which do not stop it. */
    public const WARNINGS = [
        'reports_after' => 'Deposits, DCARs, remarks or RAAF reports were saved after the import for dates these receipts cover. They may have counted these receipts; check them after the undo.',
        'sync_after' => 'A Data Sync export covering these dates was made after the import. The other office may already hold these receipts; undoing here does not remove them there.',
        'other_batches' => 'A later import batch skipped some of these OR numbers because this batch had already imported them. After the undo those receipts are in neither batch; import them again if they are needed.',
        'backfilled' => 'Some receipts were imported before version 2.42.0. Their "as imported" state was recorded when URRS was updated, so a change made before that update cannot be detected.',
    ];

    public function __construct(private PDO $db) {}

    public static function ready(PDO $db): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $ok = (int) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
                        AND table_name IN ('legacy_import_manifest','legacy_import_manifest_lines','legacy_import_rollbacks','legacy_import_undo_jobs')")->fetchColumn() === 4;
            } catch (Throwable $e) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** Can this batch be undone at all, and if not, why (plain words)? */
    public static function eligibility(array $b): array
    {
        return match ($b['status']) {
            'completed', 'partially_undone' => [true, ''],
            'undone' => [false, 'Already undone: its receipts were removed from URRS.'],
            'undoing' => [false, 'An undo of this batch is in progress.'],
            'importing' => [false, 'It is being imported right now.'],
            'failed' => [false, 'The import failed and was rolled back, so nothing of it is in URRS.'],
            'cancelled', 'refused' => [false, 'Nothing was imported from it.'],
            default => [false, 'Nothing has been imported from it yet.'],
        };
    }

    private function batch(int $id): ?array
    {
        [$and, $with] = OfficeScope::sql('office_id');
        $s = $this->db->prepare('SELECT * FROM legacy_import_batches WHERE id = ?'.$and);
        $s->execute([$id, ...$with]);

        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ── The plan ────────────────────────────────────────────────────────────

    /**
     * What an undo of this batch would do now, read from the database. Its
     * hash binds a confirmation to exactly this plan.
     */
    public function plan(array $b): array
    {
        $id = (int) $b['id'];
        [$ok, $why] = self::eligibility($b);
        $p = ['batch_id' => $id, 'eligible' => $ok, 'why' => $why, 'remove' => [], 'blocked' => [], 'missing' => [],
            'lines' => 0, 'kept_untouched' => 0, 'warnings' => [], 'block_counts' => [], 'verdict' => 'nothing', 'hash' => ''];
        if ($ok) {
            $this->db->exec('SET SESSION group_concat_max_len = 1048576');
            $q = $this->db->prepare('SELECT m.id, m.header_id, m.staging_id, m.or_no, m.post_hash, m.provenance, h.id AS h_id, '.self::HASH_SQL.' AS cur_hash,
                    (SELECT COUNT(*) FROM legacy_import_records r WHERE r.header_id = m.header_id AND r.batch_id = m.batch_id) AS marked,
                    (SELECT COUNT(*) FROM or_items i WHERE i.header_id = m.header_id) AS lines_now,
                    (SELECT COUNT(*) FROM legacy_import_manifest_lines l JOIN or_items i ON i.id = l.item_id AND i.header_id = m.header_id WHERE l.manifest_id = m.id) AS lines_present,
                    (SELECT COUNT(*) FROM legacy_import_manifest_lines l WHERE l.manifest_id = m.id) AS lines_imported,
                    (SELECT COUNT(*) FROM or_payees p WHERE p.header_id = m.header_id) AS payees,
                    (SELECT COUNT(*) FROM or_print_requests q WHERE q.or_header_id = m.header_id) AS prints
                  FROM legacy_import_manifest m LEFT JOIN or_headers h ON h.id = m.header_id
                 WHERE m.batch_id = ? AND m.state = \'imported\' ORDER BY m.id');
            $q->execute([$id]);
            $backfilled = 0;
            while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
                if ($r['provenance'] === 'backfilled') {
                    $backfilled++;
                }
                $sid = $r['staging_id'] !== null ? (int) $r['staging_id'] : null;  // the receipt's staging row (not in the plan's hash)
                if ($r['h_id'] === null) {
                    $p['missing'][] = ['m' => (int) $r['id'], 'h' => (int) $r['header_id'], 's' => $sid, 'or' => $r['or_no']];

                    continue;
                }
                $why = [];
                if ((int) $r['marked'] !== 1) {
                    $why[] = 'not_marked';
                }
                if ((int) $r['payees'] > 0) {
                    $why[] = 'participants';
                }
                if ((int) $r['prints'] > 0) {
                    $why[] = 'printed';
                }
                if ((int) $r['lines_now'] > (int) $r['lines_present']) {
                    $why[] = 'extra_lines';
                }
                if ((int) $r['lines_present'] < (int) $r['lines_imported']) {
                    $why[] = 'lines_missing';
                }
                if ($r['post_hash'] === null || $r['post_hash'] !== $r['cur_hash']) {
                    if (! array_intersect($why, ['extra_lines', 'lines_missing'])) {
                        $why[] = 'modified';
                    }
                }
                if ($why) {
                    $p['blocked'][] = ['m' => (int) $r['id'], 'h' => (int) $r['header_id'], 'or' => $r['or_no'], 'why' => $why];
                    foreach ($why as $w) {
                        $p['block_counts'][$w] = ($p['block_counts'][$w] ?? 0) + 1;
                    }
                } else {
                    $p['remove'][] = ['m' => (int) $r['id'], 'h' => (int) $r['header_id'], 's' => $sid, 'n' => (int) $r['lines_imported']];
                    $p['lines'] += (int) $r['lines_imported'];
                }
            }
            $p['warnings'] = $this->warnings($b, $backfilled);
            $p['verdict'] = $p['remove'] ? ($p['blocked'] ? 'partial' : 'complete') : ($p['blocked'] ? 'blocked' : ($p['missing'] ? 'complete' : 'nothing'));
        }
        $u = $this->db->prepare("SELECT COUNT(*) FROM legacy_import_staging WHERE batch_id = ? AND (outcome IS NULL OR outcome = 'skipped')");
        $u->execute([$id]);
        $p['kept_untouched'] = (int) $u->fetchColumn();
        $p['hash'] = hash('sha256', json_encode([$id, $b['status'], array_column($p['remove'], 'h'),
            array_map(fn ($x) => $x['h'].':'.implode(',', $x['why']), $p['blocked']), array_column($p['missing'], 'h'),
            array_map(fn ($w) => $w['n'], $p['warnings'])]));

        return $p;
    }

    /** Batch-level facts that do not block the undo but must be known. */
    private function warnings(array $b, int $backfilled): array
    {
        $id = (int) $b['id'];
        $since = (string) ($b['completed_at'] ?? $b['confirmed_at'] ?? '1970-01-01');
        $dates = 'SELECT DISTINCT h.or_date FROM legacy_import_manifest m JOIN or_headers h ON h.id = m.header_id WHERE m.batch_id = ? AND m.state = \'imported\'';
        $w = [];
        $n = 0;
        foreach (['collection_deposits' => 'collection_date', 'dcar_reports' => 'collection_date', 'collection_remarks' => 'collection_date'] as $t => $col) {
            try {
                $s = $this->db->prepare("SELECT COUNT(*) FROM `$t` WHERE GREATEST(created_at, IFNULL(updated_at, created_at)) >= ? AND `$col` IN ($dates)");
                $s->execute([$since, $id]);
                $n += (int) $s->fetchColumn();
            } catch (Throwable $e) { /* table not installed */
            }
        }
        try {
            $r = $this->db->prepare("SELECT MIN(h.or_date), MAX(h.or_date) FROM legacy_import_manifest m JOIN or_headers h ON h.id = m.header_id WHERE m.batch_id = ? AND m.state = 'imported'");
            $r->execute([$id]);
            [$d0, $d1] = $r->fetch(PDO::FETCH_NUM);
            if ($d0 !== null) {
                $s = $this->db->prepare('SELECT COUNT(*) FROM raaf_reports WHERE GREATEST(created_at, IFNULL(updated_at, created_at)) >= ? AND date_from <= ? AND date_to >= ?');
                $s->execute([$since, $d1, $d0]);
                $n += (int) $s->fetchColumn();
                $sx = $this->db->prepare("SELECT new_value FROM audit_log WHERE event_type = 'sync_export' AND created_at >= ?");
                $sx->execute([$since]);
                $sync = 0;
                foreach ($sx->fetchAll(PDO::FETCH_COLUMN) as $v) {
                    $j = json_decode((string) $v, true) ?: [];
                    $f = $j['date_from'] ?? '' ?: '0000-00-00';
                    $t = $j['date_to'] ?? '' ?: '9999-12-31';
                    if ($f <= $d1 && $t >= $d0) {
                        $sync++;
                    }
                }
                if ($sync) {
                    $w[] = ['code' => 'sync_after', 'n' => $sync];
                }
            }
        } catch (Throwable $e) { /* optional tables */
        }
        if ($n) {
            array_unshift($w, ['code' => 'reports_after', 'n' => $n]);
        }
        $o = $this->db->prepare("SELECT COUNT(*) FROM legacy_import_staging s JOIN legacy_import_batches b2 ON b2.id = s.batch_id
              WHERE s.batch_id <> ? AND b2.status IN ('completed','partially_undone') AND (s.outcome IS NULL OR s.outcome = 'skipped')
                AND (FIND_IN_SET('in_urrs', s.reasons) OR FIND_IN_SET('already_imported', s.reasons))
                AND s.or_no IN (SELECT or_no FROM legacy_import_manifest WHERE batch_id = ? AND state = 'imported')");
        $o->execute([$id, $id]);
        if ($x = (int) $o->fetchColumn()) {
            $w[] = ['code' => 'other_batches', 'n' => $x];
        }
        if ($backfilled) {
            $w[] = ['code' => 'backfilled', 'n' => $backfilled];
        }

        return $w;
    }

    // ── Undo one batch ──────────────────────────────────────────────────────

    /**
     * Undo one batch exactly as planned. $planHash is the hash of the plan
     * the administrator confirmed; if the plan computed now differs, nothing
     * is changed.
     *
     * @return array{rollback_id:int, status:string, removed:int, lines:int, blocked:int, missing:int, message:string}
     */
    public function undoBatch(int $batchId, string $by, string $planHash, string $mode = 'selected', ?int $jobId = null): array
    {
        $b = $this->batch($batchId);
        if (! $b) {
            throw new InvalidArgumentException('That import batch was not found.');
        }
        [$ok, $why] = self::eligibility($b);
        if (! $ok) {
            throw new InvalidArgumentException('Batch '.$b['batch_code'].' cannot be undone. '.$why.' Nothing was changed.');
        }
        $bk = LegacyImportService::backupStatus($this->db);
        if (! $bk['ok']) {
            throw new InvalidArgumentException($bk['message'].' Nothing was changed.');
        }
        if ((int) $this->db->query("SELECT GET_LOCK('".LegacyImportService::LOCK."', 0)")->fetchColumn() !== 1) {
            throw new InvalidArgumentException('Another legacy import or undo is running. Nothing was changed. Try again when it has finished.');
        }
        // An undo of about 100,000 receipts takes minutes, more on a slow computer.
        // PHP's time limit is restarted for every group of 500 receipts, so the
        // undo is stopped only when one group stalls (legacy_import.step_seconds).
        $step = max(1, (int) LegacyImportArchive::limits()['step_seconds']);
        $alive = fn () => @set_time_limit($step);
        $alive();
        $rid = null;
        $done = false;
        // If PHP stops anyway (its time limit, a fatal error), no catch block runs,
        // only shutdown functions: roll back there and record the attempt as failed,
        // instead of leaving it "running" (Undo All would retry it, and stop again).
        register_shutdown_function(function () use (&$rid, &$done, $b, $mode, $jobId) {
            if ($rid && ! $done) {
                $this->stoppedAbruptly($b, (int) $rid, $mode, $jobId);
            }
        });
        try {
            // While this lock is held no other undo runs: a "running" attempt left now was interrupted.
            $this->db->prepare("UPDATE legacy_import_rollbacks SET status = 'failed', finished_at = NOW(),
                    message = 'Interrupted before it finished. Its transaction was rolled back, so nothing was changed.' WHERE batch_id = ? AND status = 'running'")
                ->execute([$batchId]);
            $b = $this->batch($batchId);
            $p = $this->plan($b);
            if (! hash_equals($p['hash'], $planHash)) {
                (new AuditService)->log('legacy_import_undo_refused', 'legacy_import_batches', $b['batch_code'], null, ['mode' => $mode, 'job' => $jobId, 'reason' => 'plan changed']);
                throw new InvalidArgumentException('Something changed since the preview of batch '.$b['batch_code'].', so nothing was changed. Look at the new preview and confirm again.');
            }
            if ($p['verdict'] === 'nothing') {
                throw new InvalidArgumentException('Batch '.$b['batch_code'].' has no receipts left in URRS to undo. Nothing was changed.');
            }

            $this->db->prepare('INSERT INTO legacy_import_rollbacks (batch_id, job_id, mode, status, plan_hash, backup_job_id, n_planned, n_blocked, n_missing, blocked_summary, started_by)
                                VALUES (?, ?, ?, \'running\', ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$batchId, $jobId, $mode, $p['hash'], $bk['job']['id'], count($p['remove']), count($p['blocked']), count($p['missing']),
                    $p['block_counts'] ? json_encode($p['block_counts']) : null, $by]);
            $rid = (int) $this->db->lastInsertId();

            $this->db->beginTransaction();
            $c = $this->db->prepare("UPDATE legacy_import_batches SET status = 'undoing' WHERE id = ? AND status IN ('completed','partially_undone')");
            $c->execute([$batchId]);
            if ($c->rowCount() !== 1) {
                throw new InvalidArgumentException('Batch '.$b['batch_code'].' is no longer waiting to be undone. Nothing was changed.');
            }

            $removed = 0;
            $lines = 0;
            $in = fn (array $a) => implode(',', array_fill(0, count($a), '?'));
            // A staging row is found by its own id. By header_id, which has no index,
            // every group read all the batch's staging rows: 1.9 seconds a group,
            // nearly all of a 96,000-receipt undo (5 minutes on the test PC).
            $markRemoved = function (array $entries) use ($batchId, $in) {
                $sids = array_values(array_filter(array_column($entries, 's'), fn ($s) => $s !== null));
                if ($sids) {
                    $this->db->prepare("UPDATE legacy_import_staging SET outcome = 'removed' WHERE batch_id = ? AND id IN (".$in($sids).')')
                        ->execute(array_merge([$batchId], $sids));
                }
                $noSid = array_column(array_filter($entries, fn ($x) => $x['s'] === null), 'h');
                if ($noSid) {
                    $this->db->prepare("UPDATE legacy_import_staging SET outcome = 'removed' WHERE batch_id = ? AND header_id IN (".$in($noSid).')')
                        ->execute(array_merge([$batchId], $noSid));
                }
            };
            foreach (array_chunk($p['remove'], 500) as $chunk) {
                $alive();
                $mids = array_column($chunk, 'm');
                $hids = array_column($chunk, 'h');
                $d = $this->db->prepare('DELETE i FROM or_items i JOIN legacy_import_manifest_lines l ON l.item_id = i.id
                                          WHERE l.manifest_id IN ('.$in($mids).') AND i.header_id IN ('.$in($hids).')');
                $d->execute(array_merge($mids, $hids));
                $lines += $d->rowCount();
                $d = $this->db->prepare('DELETE FROM legacy_import_records WHERE batch_id = ? AND header_id IN ('.$in($hids).')');
                $d->execute(array_merge([$batchId], $hids));
                if ($d->rowCount() !== count($hids)) {
                    throw new RuntimeException('import markers do not match the plan');
                }
                // Only a header with no lines and no participant names left (or_payees would cascade).
                $d = $this->db->prepare('DELETE FROM or_headers WHERE id IN ('.$in($hids).')
                        AND NOT EXISTS (SELECT 1 FROM or_items i WHERE i.header_id = or_headers.id)
                        AND NOT EXISTS (SELECT 1 FROM or_payees p WHERE p.header_id = or_headers.id)');
                $d->execute($hids);
                if ($d->rowCount() !== count($hids)) {
                    throw new RuntimeException('receipts removed do not match the plan');
                }
                $removed += count($hids);
                $this->db->prepare("UPDATE legacy_import_manifest SET state = 'removed', removed_at = NOW(), rollback_id = ?, block_reason = NULL WHERE id IN (".$in($mids).')')
                    ->execute(array_merge([$rid], $mids));
                $markRemoved($chunk);
            }
            if ($removed !== count($p['remove']) || $lines !== $p['lines']) {
                throw new RuntimeException('lines removed do not match the plan');
            }
            foreach (array_chunk($p['missing'], 500) as $chunk) {
                $alive();
                $this->db->prepare("UPDATE legacy_import_manifest SET state = 'removed', removed_at = NOW(), rollback_id = ?,
                        block_reason = 'Already missing from URRS when this undo ran' WHERE id IN (".$in(array_column($chunk, 'm')).')')
                    ->execute(array_merge([$rid], array_column($chunk, 'm')));
                $markRemoved($chunk);
            }
            $setBlock = $this->db->prepare('UPDATE legacy_import_manifest SET block_reason = ? WHERE id = ?');
            foreach (array_chunk($p['blocked'], 500) as $chunk) {
                $alive();
                foreach ($chunk as $x) {
                    $setBlock->execute([mb_substr(implode('; ', array_map(fn ($w) => self::BLOCKS[$w], $x['why'])), 0, 255), $x['m']]);
                }
            }
            $alive();

            $left = $this->db->prepare("SELECT COUNT(*) FROM legacy_import_manifest WHERE batch_id = ? AND state = 'imported'");
            $left->execute([$batchId]);
            $left = (int) $left->fetchColumn();
            if ($removed === 0 && $p['missing'] === []) {
                $status = 'blocked';
                $newBatch = $b['status'];
                $rb = 'blocked';
            } else {
                $status = $left ? 'partial' : 'completed';
                $newBatch = $left ? 'partially_undone' : 'undone';
                $rb = $left ? 'partial' : 'complete';
            }
            $pl = fn (int $n, string $one, string $many) => $n.' '.($n === 1 ? $one : $many);
            $msg = $status === 'blocked'
                ? 'Nothing was removed: '.(count($p['blocked']) === 1 ? 'the remaining receipt is' : 'all '.count($p['blocked']).' remaining receipts are').' kept because of the reasons shown.'
                : $pl($removed, 'receipt', 'receipts').' and '.$pl($lines, 'line', 'lines').' removed'
                    .($p['missing'] ? '; '.$pl(count($p['missing']), 'was', 'were').' already missing' : '')
                    .($left ? '; '.$left.' kept because of the reasons shown, so this batch is only partly undone' : '; nothing of this batch is left in URRS').'.';
            $nRemoved = $this->db->prepare("SELECT COUNT(*) FROM legacy_import_manifest WHERE batch_id = ? AND state = 'removed'");
            $nRemoved->execute([$batchId]);
            $this->db->prepare("UPDATE legacy_import_batches SET status = ?, rollback_status = ?, n_removed = ?, rollback_summary = ?,
                    undone_by = IF(? = 'blocked', undone_by, ?), undone_at = IF(? = 'blocked', undone_at, NOW()) WHERE id = ? AND status = 'undoing'")
                ->execute([$newBatch, $rb, (int) $nRemoved->fetchColumn(), mb_substr($msg, 0, 500), $status, $by, $status, $batchId]);
            $this->db->prepare('UPDATE legacy_import_rollbacks SET status = ?, n_removed = ?, n_removed_lines = ?, message = ?, finished_at = NOW() WHERE id = ?')
                ->execute([$status, $removed, $lines, mb_substr($msg, 0, 500), $rid]);
            $this->db->commit();
            $done = true;
        } catch (Throwable $e) {
            $done = true;                                    // handled here, not by the shutdown function
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $user = $e instanceof InvalidArgumentException ? $e->getMessage()
                  : 'The undo of batch '.$b['batch_code'].' stopped because of a system problem. Its transaction was rolled back, so nothing was changed. It can be tried again.';
            if ($rid) {
                $this->db->prepare("UPDATE legacy_import_rollbacks SET status = 'failed', finished_at = NOW(), message = ? WHERE id = ? AND status = 'running'")
                    ->execute([mb_substr($user, 0, 500), $rid]);
                (new AuditService)->log('legacy_import_undo_failed', 'legacy_import_batches', $b['batch_code'], null, ['rollback' => $rid, 'mode' => $mode, 'job' => $jobId, 'message' => $user]);
            }
            if (! $e instanceof InvalidArgumentException) {
                Log::error('Legacy import undo '.$b['batch_code'].' failed: '.$e->getMessage());
            }
            throw $e instanceof InvalidArgumentException ? $e : new RuntimeException($user);
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('".LegacyImportService::LOCK."')");
        }
        (new AuditService)->log($status === 'blocked' ? 'legacy_import_undo_blocked' : 'legacy_import_undo', 'legacy_import_batches', $b['batch_code'], null,
            ['rollback' => $rid, 'mode' => $mode, 'job' => $jobId, 'result' => $status, 'receipts_removed' => $removed, 'lines_removed' => $lines,
                'kept' => count($p['blocked']), 'already_missing' => count($p['missing']), 'backup_job' => $bk['job']['id']]);

        return ['rollback_id' => $rid, 'status' => $status, 'removed' => $removed, 'lines' => $lines, 'blocked' => count($p['blocked']),
            'missing' => count($p['missing']), 'message' => $msg, 'batch_code' => $b['batch_code']];
    }

    /**
     * PHP stopped an undo before it finished (its time limit, or a fatal error),
     * so no catch block ran. Called from a shutdown function: roll back, record
     * the attempt as failed with the reason, count it for an Undo All job, and
     * free the locks. Nothing of the batch was changed.
     */
    private function stoppedAbruptly(array $b, int $rid, string $mode, ?int $jobId): void
    {
        @set_time_limit(0);                                  // the rollback itself must be allowed to finish
        $err = error_get_last();
        $msg = $err && str_contains((string) $err['message'], 'Maximum execution time')
            ? 'The undo was stopped because it took longer than this computer allows. Its transaction was rolled back, so nothing was changed. '
              .'If it stops again, ask the system administrator to give MySQL more memory (Installation Guide, Part B step 9).'
            : 'The undo stopped because of a system problem. Its transaction was rolled back, so nothing was changed. It can be tried again.';
        try {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $u = $this->db->prepare("UPDATE legacy_import_rollbacks SET status = 'failed', finished_at = NOW(), message = ? WHERE id = ? AND status = 'running'");
            $u->execute([$msg, $rid]);
            if ($jobId && $u->rowCount() === 1) {
                $this->bump($jobId, 'failed');
            }
            Log::error('Legacy import undo '.$b['batch_code'].' was stopped before it finished: '.($err['message'] ?? 'no PHP error recorded'));
            (new AuditService)->log('legacy_import_undo_failed', 'legacy_import_batches', $b['batch_code'], null, ['rollback' => $rid, 'mode' => $mode, 'job' => $jobId, 'message' => $msg]);
            $this->db->query("SELECT RELEASE_LOCK('".LegacyImportService::LOCK."')");
            if ($jobId) {
                $this->db->query("SELECT RELEASE_LOCK('".self::JOB_LOCK."')");
            }
        } catch (Throwable $e) {
            Log::error('Legacy import undo '.$b['batch_code'].': the stop could not be recorded: '.$e->getMessage());
        }
    }

    public function attempts(int $batchId): array
    {
        $s = $this->db->prepare('SELECT * FROM legacy_import_rollbacks WHERE batch_id = ? ORDER BY id DESC');
        $s->execute([$batchId]);

        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Undo All ────────────────────────────────────────────────────────────

    /** The plan of every batch that still has receipts in URRS, newest import first. */
    public function planAll(): array
    {
        $rows = $this->db->query("SELECT * FROM legacy_import_batches WHERE status IN ('completed','partially_undone')
                                   ORDER BY COALESCE(completed_at, created_at) DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
        $plans = [];
        $tot = ['remove' => 0, 'lines' => 0, 'blocked' => 0, 'missing' => 0, 'untouched' => 0];
        foreach ($rows as $b) {
            $p = $this->plan($b);
            $plans[] = ['b' => $b, 'p' => $p];
            $tot['remove'] += count($p['remove']);
            $tot['lines'] += $p['lines'];
            $tot['blocked'] += count($p['blocked']);
            $tot['missing'] += count($p['missing']);
            $tot['untouched'] += $p['kept_untouched'];
        }
        $by = $this->db->query('SELECT status, COUNT(*) FROM legacy_import_batches GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
        $hash = hash('sha256', json_encode(array_map(fn ($x) => [(int) $x['b']['id'], $x['p']['hash']], $plans)));

        return ['plans' => $plans, 'totals' => $tot, 'by_status' => $by, 'hash' => $hash];
    }

    public function runningJob(): ?array
    {
        return $this->db->query("SELECT * FROM legacy_import_undo_jobs WHERE status = 'running' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function job(int $id): ?array
    {
        $s = $this->db->prepare('SELECT * FROM legacy_import_undo_jobs WHERE id = ?');
        $s->execute([$id]);
        $j = $s->fetch(PDO::FETCH_ASSOC);
        if (! $j) {
            return null;
        }
        $j['plan'] = json_decode((string) $j['plan'], true) ?: [];
        $a = $this->db->prepare('SELECT r.*, b.batch_code FROM legacy_import_rollbacks r JOIN legacy_import_batches b ON b.id = r.batch_id WHERE r.job_id = ? ORDER BY r.id');
        $a->execute([$id]);
        $j['attempts'] = $a->fetchAll(PDO::FETCH_ASSOC);

        return $j;
    }

    /** Start Undo All after the typed phrase, bound to the plan that was shown. */
    public function startJob(string $by, string $planHash, string $phrase): int
    {
        if (trim($phrase) !== self::PHRASE_ALL) {
            throw new InvalidArgumentException('Type '.self::PHRASE_ALL.' exactly to confirm. Nothing was changed.');
        }
        if ($this->runningJob()) {
            throw new InvalidArgumentException('An Undo All is already in progress. Continue or stop it first. Nothing was changed.');
        }
        $all = $this->planAll();
        if (! hash_equals($all['hash'], $planHash)) {
            throw new InvalidArgumentException('Something changed since the preview, so nothing was changed. Look at the new preview and confirm again.');
        }
        $todo = array_values(array_filter($all['plans'], fn ($x) => in_array($x['p']['verdict'], ['complete', 'partial', 'blocked'], true)));
        if (! $todo) {
            throw new InvalidArgumentException('No import batch has receipts left in URRS. Nothing was changed.');
        }
        $bk = LegacyImportService::backupStatus($this->db);
        if (! $bk['ok']) {
            throw new InvalidArgumentException($bk['message'].' Nothing was changed.');
        }
        $plan = array_map(fn ($x) => ['id' => (int) $x['b']['id'], 'code' => $x['b']['batch_code'], 'hash' => $x['p']['hash']], $todo);
        try {
            $this->db->prepare('INSERT INTO legacy_import_undo_jobs (status, plan, plan_hash, n_batches, started_by) VALUES (\'running\', ?, ?, ?, ?)')
                ->execute([json_encode($plan), $planHash, count($plan), $by]);
        } catch (PDOException $e) {
            throw new InvalidArgumentException('An Undo All is already in progress. Continue or stop it first. Nothing was changed.');
        }
        $id = (int) $this->db->lastInsertId();
        (new AuditService)->log('legacy_import_undo_all_start', 'legacy_import_undo_jobs', (string) $id, null,
            ['batches' => array_column($plan, 'code'), 'receipts' => $all['totals']['remove'], 'kept' => $all['totals']['blocked']]);

        return $id;
    }

    /**
     * Undo the next batch of a running job (one transaction). Safe to call
     * again after an interruption: a batch already handled by this job is
     * never handled twice.
     */
    public function step(int $jobId, string $by): array
    {
        if ((int) $this->db->query("SELECT GET_LOCK('".self::JOB_LOCK."', 0)")->fetchColumn() !== 1) {
            return ['busy' => true] + $this->progress($jobId);
        }
        try {
            $j = $this->job($jobId);
            if (! $j) {
                throw new InvalidArgumentException('That Undo All job was not found.');
            }
            if ($j['status'] !== 'running') {
                return $this->progress($jobId);
            }
            // A batch is handled once this job has a finished attempt for it. An attempt left
            // "running" was interrupted: its transaction rolled back, so the batch is tried again.
            $handled = array_map('intval', array_column(array_filter($j['attempts'], fn ($a) => $a['status'] !== 'running'), 'batch_id'));
            $next = null;
            foreach ($j['plan'] as $x) {
                if (! in_array($x['id'], $handled, true)) {
                    $next = $x;
                    break;
                }
            }
            if ($next === null) {
                return $this->finishJob($jobId);
            }

            $b = $this->batch($next['id']);
            [$ok, $why] = $b ? self::eligibility($b) : [false, 'The batch was not found.'];
            if (! $ok && $b && $b['status'] === 'undone') {
                $this->recordJobOutcome($jobId, $next, 'completed', 'Already undone on its own while this job ran; nothing left to do.', $by);
            } elseif (! $ok) {
                $this->recordJobOutcome($jobId, $next, 'blocked', 'Not undone by this job: '.$why, $by);
            } else {
                try {
                    $r = $this->undoBatch($next['id'], $by, $next['hash'], 'all', $jobId);
                    $this->bump($jobId, $r['status']);
                } catch (InvalidArgumentException $e) {
                    // Refused before any change (plan changed, backup, lock): record it for this job.
                    if (str_contains($e->getMessage(), 'Another legacy import or undo is running')) {
                        return ['busy' => true] + $this->progress($jobId);
                    }
                    $this->recordJobOutcome($jobId, $next, 'blocked', $e->getMessage(), $by);
                } catch (RuntimeException $e) {
                    $this->bump($jobId, 'failed');
                }
            }
            $p = $this->progress($jobId);

            return $p['done'] >= $p['total'] ? $this->finishJob($jobId) : $p;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('".self::JOB_LOCK."')");
        }
    }

    private function recordJobOutcome(int $jobId, array $x, string $status, string $msg, string $by): void
    {
        $this->db->prepare('INSERT INTO legacy_import_rollbacks (batch_id, job_id, mode, status, plan_hash, message, started_by, finished_at) VALUES (?, ?, \'all\', ?, ?, ?, ?, NOW())')
            ->execute([$x['id'], $jobId, $status, $x['hash'], mb_substr($msg, 0, 500), $by]);
        $this->bump($jobId, $status);
    }

    private function bump(int $jobId, string $status): void
    {
        $col = ['completed' => 'n_complete', 'partial' => 'n_partial', 'blocked' => 'n_blocked', 'failed' => 'n_failed'][$status] ?? 'n_failed';
        $this->db->prepare("UPDATE legacy_import_undo_jobs SET n_done = n_done + 1, $col = $col + 1 WHERE id = ? AND status = 'running'")->execute([$jobId]);
    }

    public function progress(int $jobId): array
    {
        $j = $this->job($jobId);
        if (! $j) {
            return ['done' => 0, 'total' => 0, 'status' => 'missing'];
        }

        return ['job' => $jobId, 'status' => $j['status'], 'done' => (int) $j['n_done'], 'total' => (int) $j['n_batches'],
            'complete' => (int) $j['n_complete'], 'partial' => (int) $j['n_partial'], 'blocked' => (int) $j['n_blocked'], 'failed' => (int) $j['n_failed'],
            'message' => (string) $j['message'], 'finished' => $j['status'] !== 'running'];
    }

    private function finishJob(int $jobId): array
    {
        $p = $this->progress($jobId);
        if ($p['status'] === 'running') {
            $all = $p['complete'] === $p['total'];
            $msg = $all ? sprintf('All %d batches were undone completely.', $p['total'])
                        : sprintf('%d of %d batches undone completely; %d partly, %d not undone (kept or blocked), %d failed. See each batch.',
                            $p['complete'], $p['total'], $p['partial'], $p['blocked'], $p['failed']);
            $this->db->prepare("UPDATE legacy_import_undo_jobs SET status = ?, finished_at = NOW(), message = ? WHERE id = ? AND status = 'running'")
                ->execute([$all ? 'completed' : 'partial', $msg, $jobId]);
            (new AuditService)->log('legacy_import_undo_all_finish', 'legacy_import_undo_jobs', (string) $jobId, null,
                ['result' => $all ? 'completed' : 'partial'] + array_intersect_key($p, array_flip(['total', 'complete', 'partial', 'blocked', 'failed'])));
        }

        return $this->progress($jobId);
    }

    /** Stop a job between batches: what was undone stays undone, the rest is untouched. */
    public function stopJob(int $jobId, string $by): void
    {
        if ((int) $this->db->query("SELECT GET_LOCK('".self::JOB_LOCK."', 10)")->fetchColumn() !== 1) {
            throw new InvalidArgumentException('A batch is being undone right now. Try again in a moment.');
        }
        try {
            $p = $this->progress($jobId);
            if ($p['status'] !== 'running') {
                throw new InvalidArgumentException('This Undo All is not running.');
            }
            $msg = sprintf('Stopped by %s after %d of %d batches. The other batches were not touched.', $by, $p['done'], $p['total']);
            $this->db->prepare("UPDATE legacy_import_undo_jobs SET status = 'stopped', finished_at = NOW(), message = ? WHERE id = ? AND status = 'running'")
                ->execute([$msg, $jobId]);
            (new AuditService)->log('legacy_import_undo_all_stop', 'legacy_import_undo_jobs', (string) $jobId, null, ['done' => $p['done'], 'total' => $p['total']]);
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('".self::JOB_LOCK."')");
        }
    }
}
