<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Services\Backup\Backups;
use App\Support\OfficeScope;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * LegacyImportService — Maintenance -> Legacy Data Import (v2.41.0).
 *
 * Brings the legacy Visual FoxPro system's own receipts into URRS as
 * read-only history, in stages, each one recorded on its batch:
 *
 *   uploaded   the ZIP is stored with its SHA-256 and its folders listed;
 *   inspected  one folder chosen; its tables extracted, checked against the
 *              legacy layout and counted;
 *   mapped     the administrator confirmed the field mapping and mapped each
 *              legacy fund to a URRS fund;
 *   staged     every receipt read, converted and sorted into
 *              legacy_import_staging (a dry run: no receipt is touched);
 *              review receipts await an administrator's decision;
 *   completed  imported in ONE database transaction, verified, recorded;
 *   failed     the transaction was rolled back; nothing was imported;
 *   undone     a completed batch's receipts were removed again.
 *
 * Imported receipts keep their OR number and date. They are inserted
 * directly, never through OrService::issue(): the OR number allocator, the
 * active range, the recycled numbers, the issuance audit row (or_create) and
 * the Low OR Number Alert count are not involved, and nothing is printed.
 * legacy_import_records marks them; OrController refuses to edit, cancel,
 * delete or print them, and the Legacy System Export never sends them back.
 */
final class LegacyImportService
{
    public const PERM_GROUP = 'misc';

    public const PERM_SLOT = 6;          // Administration: Legacy Data Import

    public const LOCK = 'urrs_legacy_import';

    public function __construct(private PDO $db) {}

    private static ?bool $ready = null;

    public static function ready(PDO $db): bool
    {
        if (self::$ready === true) {
            return true;
        }           // once installed, it stays installed for this request
        try {
            return self::$ready = (int) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
                AND table_name IN ('legacy_import_batches','legacy_import_staging','legacy_import_records')")->fetchColumn() === 3;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Is this receipt an imported legacy receipt? (false when the tables are not there) */
    public static function isImported(PDO $db, int $headerId): ?array
    {
        if (! self::ready($db)) {
            return null;
        }
        $s = $db->prepare('SELECT r.batch_id, r.imported_at, b.batch_code FROM legacy_import_records r
                             JOIN legacy_import_batches b ON b.id = r.batch_id WHERE r.header_id = ?');
        $s->execute([$headerId]);

        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ── Batches ──────────────────────────────────────────────────────────────

    public function find(int $id): ?array
    {
        [$and, $with] = OfficeScope::sql('office_id');
        $s = $this->db->prepare('SELECT * FROM legacy_import_batches WHERE id = ?'.$and);
        $s->execute([$id, ...$with]);
        $b = $s->fetch(PDO::FETCH_ASSOC);
        if (! $b) {
            return null;
        }
        foreach (['source_files', 'mapping', 'summary'] as $k) {
            $b[$k] = $b[$k] ? (json_decode($b[$k], true) ?: []) : [];
        }

        return $b;
    }

    public function recent(int $n = 20): array
    {
        [$and, $with] = OfficeScope::sql('office_id');
        $s = $this->db->prepare('SELECT id, batch_code, status, source_name, source_sha256, source_folder, created_by, created_at, completed_at, summary
                                   FROM legacy_import_batches WHERE 1 = 1'.$and.' ORDER BY id DESC LIMIT '.max(1, $n));
        $s->execute($with);

        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Batch statuses in plain words. */
    public const STATUS_LABELS = [
        'uploaded' => 'Uploaded: choose the folder', 'inspected' => 'Check the mapping', 'mapped' => 'Ready to validate',
        'staged' => 'Ready to import: decide and confirm', 'importing' => 'Importing', 'completed' => 'Imported',
        'failed' => 'Failed: nothing imported', 'refused' => 'Upload refused', 'cancelled' => 'Cancelled',
        'undoing' => 'Undo in progress', 'partially_undone' => 'Partly undone', 'undone' => 'Undone',
    ];

    public const ROLLBACK_LABELS = ['none' => 'Not undone', 'partial' => 'Partly undone', 'complete' => 'Undone', 'blocked' => 'Undo blocked'];

    /** Audit trail events in plain words. */
    public const AUDIT_LABELS = [
        'legacy_import_upload' => 'File uploaded', 'legacy_import_refused' => 'Upload refused', 'legacy_import_inspect' => 'Folder read',
        'legacy_import_mapping' => 'Mapping confirmed', 'legacy_import_validate' => 'Validated', 'legacy_import_decision' => 'Review decision',
        'legacy_import_complete' => 'Imported', 'legacy_import_failed' => 'Import failed (nothing imported)', 'legacy_import_cancel' => 'Cancelled',
        'legacy_import_report' => 'Report downloaded', 'legacy_import_undo' => 'Undone', 'legacy_import_undo_blocked' => 'Undo blocked (nothing removed)',
        'legacy_import_undo_failed' => 'Undo failed (nothing changed)', 'legacy_import_undo_refused' => 'Undo refused: changed since the preview',
        'legacy_import_undo_all_start' => 'Undo All started', 'legacy_import_undo_all_finish' => 'Undo All finished', 'legacy_import_undo_all_stop' => 'Undo All stopped',
    ];

    private const HISTORY_SORTS = [
        'new' => 'created_at DESC, id DESC', 'old' => 'created_at ASC, id ASC', 'file' => 'source_name ASC, id DESC',
        'status' => 'status ASC, id DESC', 'imported' => 'n_imported DESC, id DESC',
    ];

    /**
     * One page of the import history. Every filter is checked against a
     * fixed list or bound as a value; the sort is chosen from a fixed list.
     *
     * @param  array{from?:string,to?:string,user?:string,status?:string,file?:string,rollback?:string,sort?:string}  $f
     * @return array{rows:array, total:int}
     */
    public function history(array $f, int $page, int $per = 25): array
    {
        $w = ['1 = 1'];
        $a = [];
        [$and, $with] = OfficeScope::sql('office_id');
        if ($and !== '') {
            $w[] = substr($and, 5);
            $a = $with;
        }
        $date = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';
        if ($d = $date($f['from'] ?? '')) {
            $w[] = 'created_at >= ?';
            $a[] = "$d 00:00:00";
        }
        if ($d = $date($f['to'] ?? '')) {
            $w[] = 'created_at <= ?';
            $a[] = "$d 23:59:59";
        }
        if (($f['user'] ?? '') !== '') {
            $w[] = 'created_by = ?';
            $a[] = (string) $f['user'];
        }
        if (isset(self::STATUS_LABELS[$f['status'] ?? ''])) {
            $w[] = 'status = ?';
            $a[] = $f['status'];
        }
        if (trim((string) ($f['file'] ?? '')) !== '') {
            $w[] = 'source_name LIKE ?';
            $a[] = '%'.addcslashes(trim((string) $f['file']), '%_\\').'%';
        }
        $counts = self::hasCounts($this->db);
        if ($counts && isset(self::ROLLBACK_LABELS[$f['rollback'] ?? ''])) {
            $w[] = 'rollback_status = ?';
            $a[] = $f['rollback'];
        }
        $order = self::HISTORY_SORTS[$f['sort'] ?? 'new'] ?? self::HISTORY_SORTS['new'];
        if (! $counts && str_contains($order, 'n_imported')) {
            $order = self::HISTORY_SORTS['new'];
        }
        $where = implode(' AND ', $w);
        $c = $this->db->prepare("SELECT COUNT(*) FROM legacy_import_batches WHERE $where");
        $c->execute($a);
        $cols = 'id, batch_code, status, source_name, source_size, created_by, created_at, completed_at, undone_at, undone_by, error_message'
              .($counts ? ', n_examined, n_imported, n_imported_lines, n_skipped, n_removed, rollback_status, failed_stage' : ', NULL AS n_imported, NULL AS rollback_status');
        $s = $this->db->prepare("SELECT $cols FROM legacy_import_batches WHERE $where ORDER BY $order LIMIT ".max(1, $per).' OFFSET '.max(0, ($page - 1) * $per));
        $s->execute($a);

        return ['rows' => $s->fetchAll(PDO::FETCH_ASSOC), 'total' => (int) $c->fetchColumn()];
    }

    /** The users who started imports, for the history filter. */
    public function historyUsers(): array
    {
        [$and, $with] = OfficeScope::sql('office_id');
        $s = $this->db->prepare('SELECT DISTINCT created_by FROM legacy_import_batches WHERE 1 = 1'.$and.' ORDER BY created_by');
        $s->execute($with);

        return $s->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Import and undo events from the audit log (append-only), newest first. */
    public function auditTrail(int $page, int $per = 20, ?string $batchCode = null): array
    {
        $w = "(event_type LIKE 'legacy\\_import%')";
        $a = [];
        if ($batchCode !== null) {
            $w .= ' AND record_key = ?';
            $a[] = $batchCode;
        }
        $c = $this->db->prepare("SELECT COUNT(*) FROM audit_log WHERE $w");
        $c->execute($a);
        $s = $this->db->prepare("SELECT id, event_type, table_name, record_key, username, new_value, created_at FROM audit_log WHERE $w ORDER BY id DESC LIMIT "
                                .max(1, $per).' OFFSET '.max(0, ($page - 1) * $per));
        $s->execute($a);

        return ['rows' => $s->fetchAll(PDO::FETCH_ASSOC), 'total' => (int) $c->fetchColumn()];
    }

    public function dir(string $code): string
    {
        if (! preg_match('/^LIM-\d{8}-\d{4}$/', $code)) {
            throw new RuntimeException('Invalid batch code.');
        }

        return storage_path('app/legacy_imports/').$code;
    }

    /** Store an upload as a new batch and list its folders. */
    public function create(?array $file, string $by): array
    {
        $why = LegacyImportArchive::checkUpload($file);
        if ($why !== null) {
            $this->refused($file, $why, $by);
            throw new InvalidArgumentException($why);
        }

        $day = date('Ymd');
        $n = (int) $this->db->query("SELECT COUNT(*) FROM legacy_import_batches WHERE batch_code LIKE 'LIM-{$day}-%'")->fetchColumn();
        $code = sprintf('LIM-%s-%04d', $day, $n + 1);
        $dir = $this->dir($code);
        if (! is_dir(dirname($dir)) && ! @mkdir(dirname($dir), 0750, true)) {
            throw new RuntimeException('The import storage folder could not be created.');
        }
        if (! @mkdir($dir, 0750)) {
            throw new RuntimeException('The batch folder could not be created.');
        }
        $zip = "$dir/source.zip";
        if (! move_uploaded_file((string) $file['tmp_name'], $zip) && ! (app()->runningUnitTests() && copy((string) $file['tmp_name'], $zip))) {
            @rmdir($dir);
            throw new RuntimeException('The upload could not be stored.');
        }
        try {
            $toc = LegacyImportArchive::inspect($zip);
        } catch (Throwable $e) {
            $this->refused(['name' => $file['name'], 'size' => filesize($zip), 'sha256' => hash_file('sha256', $zip)], $e->getMessage(), $by, $code);
            @unlink($zip);
            @rmdir($dir);
            throw $e instanceof RuntimeException ? new InvalidArgumentException($e->getMessage()) : $e;
        }
        if (! $toc['folders']) {
            $this->refused(['name' => $file['name'], 'size' => filesize($zip), 'sha256' => hash_file('sha256', $zip)], 'No folder in this archive holds both orrec.dbf and ordet.dbf.', $by, $code);
            @unlink($zip);
            @rmdir($dir);
            throw new InvalidArgumentException('No folder in this archive holds both orrec.dbf and ordet.dbf.');
        }
        $sha = hash_file('sha256', $zip);
        $name = mb_substr(preg_replace('/[^\w .()\-]/u', '_', basename((string) $file['name'])), 0, 255);
        $this->db->prepare('INSERT INTO legacy_import_batches (batch_code, status, source_name, source_sha256, source_size, source_files, created_by, office_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$code, 'uploaded', $name, $sha, filesize($zip), json_encode(['toc' => $toc]), $by, OfficeScope::ownerId()]);
        $id = (int) $this->db->lastInsertId();
        $prev = $this->db->prepare("SELECT batch_code FROM legacy_import_batches WHERE source_sha256 = ? AND id <> ? AND status = 'completed'");
        $prev->execute([$sha, $id]);
        (new AuditService)->log('legacy_import_upload', 'legacy_import_batches', $code, null,
            ['file' => $name, 'sha256' => $sha, 'size' => filesize($zip), 'folders' => array_keys($toc['folders'])]);

        return ['id' => $id, 'code' => $code, 'previous' => $prev->fetchAll(PDO::FETCH_COLUMN)];
    }

    /**
     * Record an upload that was refused, so that every attempt has a batch:
     * status 'refused', nothing stored, nothing imported. A request with no
     * file at all is not an attempt and is not recorded.
     */
    private function refused(?array $file, string $why, string $by, ?string $code = null): void
    {
        if (! $file || (isset($file['error']) && $file['error'] === UPLOAD_ERR_NO_FILE) || ! self::hasCounts($this->db)) {
            return;
        }
        try {
            $size = (int) ($file['size'] ?? 0);
            $sha = (string) ($file['sha256'] ?? (isset($file['tmp_name']) && is_file((string) $file['tmp_name']) ? hash_file('sha256', (string) $file['tmp_name']) : ''));
            if ($code === null) {
                $day = date('Ymd');
                $n = (int) $this->db->query("SELECT COUNT(*) FROM legacy_import_batches WHERE batch_code LIKE 'LIM-{$day}-%'")->fetchColumn();
                $code = sprintf('LIM-%s-%04d', $day, $n + 1);
            }
            $name = mb_substr(preg_replace('/[^\w .()\-]/u', '_', basename((string) ($file['name'] ?? '(unnamed)'))), 0, 255);
            $this->db->prepare("INSERT INTO legacy_import_batches (batch_code, status, source_name, source_sha256, source_size, created_by, office_id, error_message, failed_stage, failed_at)
                                VALUES (?, 'refused', ?, ?, ?, ?, ?, ?, 'upload', NOW())")
                ->execute([$code, $name, str_pad($sha, 64, '0'), $size, $by, OfficeScope::ownerId(), mb_substr($why.' Nothing was stored or imported.', 0, 500)]);
            (new AuditService)->log('legacy_import_refused', 'legacy_import_batches', $code, null, ['file' => $name, 'size' => $size, 'reason' => $why]);
        } catch (Throwable $e) {
            Log::error('Legacy import: recording a refused upload failed: '.$e->getMessage());
        }
    }

    /** Are the v2.42.0 batch columns there (csc_or_legacy_import_rollback.sql)? */
    public static function hasCounts(PDO $db): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $db->query('SELECT n_examined, rollback_status FROM legacy_import_batches LIMIT 0');
                $ok = true;
            } catch (Throwable $e) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** Extract one folder's tables, check them against the legacy layout, and count them. */
    public function selectFolder(array $b, string $folder, string $by): void
    {
        if (! in_array($b['status'], ['uploaded', 'inspected', 'mapped'], true)) {
            throw new InvalidArgumentException('This batch is past choosing its folder.');
        }
        $dir = $this->dir($b['batch_code']);
        foreach (['orrec_current.dbf', 'ordet.dbf', 'orrec_archive.dbf', 'orrec_archive.zip'] as $f) {
            @unlink("$dir/$f");
        }
        @set_time_limit(900);
        try {
            $files = LegacyImportArchive::extract("$dir/source.zip", $folder, $dir);
        } catch (RuntimeException $e) {
            throw new InvalidArgumentException($e->getMessage());
        }

        $tables = [];
        $funds = [];
        foreach ($files as $role => $info) {
            $r = new DbfReader("$dir/{$info['file']}");
            $want = $role === 'details' ? LegacyExportService::ORDET_FIELDS : LegacyExportService::ORREC_FIELDS;
            if ($r->layout() !== $want) {
                throw new InvalidArgumentException(($role === 'details' ? 'ordet.dbf' : 'orrec.dbf').' does not have the legacy OR table layout, so it cannot be mapped safely.');
            }
            $st = ['deleted' => 0, 'active' => 0, 'cancelled' => 0, 'min_date' => null, 'max_date' => null, 'non_ascii' => 0];
            foreach ($r->records() as $rec) {
                if ($rec['deleted']) {
                    $st['deleted']++;

                    continue;
                }
                $st['active']++;
                if (preg_match('/[\x80-\xFF]/', implode('', $rec['raw']))) {
                    $st['non_ascii']++;
                }
                [$d] = DbfReader::decode('D', $rec['raw']['ORDATE']);
                if ($d !== null) {
                    $st['min_date'] = min($st['min_date'] ?? $d, $d);
                    $st['max_date'] = max($st['max_date'] ?? $d, $d);
                }
                if ($role !== 'details') {
                    if (strtoupper(trim($rec['raw']['CANCEL'])) === 'T') {
                        $st['cancelled']++;
                    }
                    $fk = trim($rec['raw']['FUND_NO']);
                    $funds[$fk]['desc'] = $funds[$fk]['desc'] ?? DbfReader::text($rec['raw']['FUNDDESC']);
                    $funds[$fk]['count'] = ($funds[$fk]['count'] ?? 0) + 1;
                }
            }
            $tables[$role] = $info + ['info' => $r->info(), 'fields' => $r->layout(), 'stats' => $st];
        }
        ksort($funds);
        $sf = $b['source_files'];
        $sf['tables'] = $tables;
        $sf['funds'] = $funds;
        $this->db->prepare("UPDATE legacy_import_batches SET status = 'inspected', source_folder = ?, source_files = ?, mapping = NULL, summary = NULL WHERE id = ?")
            ->execute([$folder, json_encode($sf, JSON_UNESCAPED_UNICODE), $b['id']]);
        $this->db->prepare('DELETE FROM legacy_import_staging WHERE batch_id = ?')->execute([$b['id']]);
        (new AuditService)->log('legacy_import_inspect', 'legacy_import_batches', $b['batch_code'], null,
            ['folder' => $folder, 'files' => array_map(fn ($t) => ['entry' => $t['entry'], 'sha256' => $t['sha256'], 'records' => $t['info']['complete']], $tables)]);
    }

    /** "Do not import" in the fund mapping; '' means not chosen yet. */
    public const FUND_SKIP = '-';

    /**
     * Save the confirmed mapping. $fundMap: legacy fund number => URRS fund
     * number, or FUND_SKIP for "do not import these receipts". Every legacy
     * fund needs an explicit choice: a fund left unchosen is refused by name,
     * never taken as "do not import".
     */
    public function saveMapping(array $b, array $fundMap, bool $confirmed, string $by): void
    {
        if (! in_array($b['status'], ['inspected', 'mapped', 'staged', 'failed'], true)) {
            throw new InvalidArgumentException('Choose the folder with the legacy data first.');
        }
        $urrs = $this->db->query('SELECT fund_no FROM funds')->fetchAll(PDO::FETCH_COLUMN);
        $map = [];
        $open = [];
        foreach ($b['source_files']['funds'] ?? [] as $legacy => $info) {
            $to = trim((string) ($fundMap[(string) $legacy] ?? ''));
            $name = 'old fund '.((string) $legacy === '' ? '(blank)' : $legacy).' ('.trim((string) ($info['desc'] ?? '')).', '
                  .number_format((int) ($info['count'] ?? 0)).' receipt'.((int) ($info['count'] ?? 0) === 1 ? '' : 's').')';
            if ($to === '') {
                $open[] = $name;

                continue;
            }
            if ($to !== self::FUND_SKIP && ! in_array($to, $urrs, true)) {
                throw new InvalidArgumentException('For '.$name.', choose a URRS fund from the list.');
            }
            $map[(string) $legacy] = $to === self::FUND_SKIP ? null : $to;
        }
        if ($open) {
            throw new InvalidArgumentException('Choose a URRS fund, or "Do not import", for '.implode(' and ', $open).'. Nothing was saved.');
        }
        if (! $confirmed) {
            throw new InvalidArgumentException('Tick "I checked the receipts and the funds above" to confirm the mapping. Nothing was saved.');
        }
        $mapping = ['version' => 1, 'funds' => $map, 'unclassified_code' => LegacyImportRules::UNCLASSIFIED_CODE, 'confirmed_by' => $by];
        // Confirming the mapping again discards the validation, not the Import Starting Date chosen for it.
        $start = $b['summary']['start_date'] ?? $b['mapping']['start_date'] ?? null;
        if ($start !== null) {
            $mapping['start_date'] = $start;
        }
        $this->db->prepare("UPDATE legacy_import_batches SET status = 'mapped', mapping = ?, mapped_by = ?, mapped_at = NOW(), summary = NULL WHERE id = ?")
            ->execute([json_encode($mapping), $by, $b['id']]);
        $this->db->prepare('DELETE FROM legacy_import_staging WHERE batch_id = ?')->execute([$b['id']]);
        (new AuditService)->log('legacy_import_mapping', 'legacy_import_batches', $b['batch_code'], $b['mapping'] ?: null, $mapping);
    }

    // ── Dry run ─────────────────────────────────────────────────────────────

    /** The Import Starting Date to show: the one last validated with, else the initial value. */
    public static function shownStartDate(array $b): string
    {
        return (string) ($b['summary']['start_date'] ?? $b['mapping']['start_date'] ?? LegacyImportRules::START_DATE_INITIAL);
    }

    /**
     * Read every receipt, sort it, and fill the staging table. Changes no receipt.
     *
     * $startDate is the Import Starting Date: receipts whose own date (ORDATE
     * of the header) is earlier are excluded, with their lines. There is no
     * end date to choose: the latest date is the latest eligible receipt
     * found, and receipts after the Legacy Cutoff Date are never eligible
     * (URRS issued them). The result, the date included, is kept with the
     * batch, and Import takes exactly the receipts sorted here.
     */
    public function stage(array $b, string $by, string $startDate): array
    {
        if (! in_array($b['status'], ['mapped', 'staged', 'failed'], true)) {
            throw new InvalidArgumentException('Confirm the mapping first (step 3: choose a URRS fund for each old fund, tick the box and press Confirm the mapping).');
        }
        $cutoff = LegacyCutoff::get();
        if ($cutoff === null) {
            throw new InvalidArgumentException('Nothing was validated: the Legacy Cutoff Date is not set. Set it in System Settings first (the last day the old system issued receipts of its own).');
        }
        $startDate = LegacyImportRules::startDate($startDate);
        @set_time_limit(1800);
        $dir = $this->dir($b['batch_code']);
        $tables = $b['source_files']['tables'] ?? [];

        // 1. Headers. Within one file, an active record wins over a deleted copy
        //    of the same OR number (a receipt deleted and entered again); only
        //    two ACTIVE records with one number are a repeat. Across files the
        //    current file wins over the archive, and the two are compared.
        $H = [];
        $dupDiff = [];
        $stats = ['repeated_identical' => 0, 'repeated_differs' => 0, 'repeated_in_file' => 0, 'deleted_copies' => 0];
        foreach (['current', 'archive'] as $src) {
            if (! isset($tables[$src])) {
                continue;
            }
            $pick = [];                                       // key => chosen record of this file
            $r = new DbfReader("$dir/{$tables[$src]['file']}");
            foreach ($r->records() as $rec) {
                $h = LegacyImportRules::header($rec['raw']);
                $key = $h['or_no'] !== '' ? $h['or_no'] : '#'.$src.$rec['recno'];
                // Raw records are kept as one compact string each (memory: about 37,000 headers).
                $rec2 = ['h' => $h, 'raw' => implode("\x1F", array_map('trim', $rec['raw'])), 'src' => $src, 'recno' => $rec['recno'],
                    'deleted' => $rec['deleted'], 'repeated' => ''];
                if (! isset($pick[$key])) {
                    $pick[$key] = $rec2;

                    continue;
                }
                if ($rec['deleted']) {
                    $stats['deleted_copies']++;

                    continue;
                }               // a deleted copy never wins
                if ($pick[$key]['deleted']) {
                    $stats['deleted_copies']++;
                    $pick[$key] = $rec2;

                    continue;
                }
                $pick[$key]['repeated'] = 'in_file';
                $stats['repeated_in_file']++;           // two active records
            }
            foreach ($pick as $key => $rec2) {
                if (! isset($H[$key])) {
                    $H[$key] = $rec2;

                    continue;
                }
                // An archived copy of a receipt the current file also holds.
                $names = array_column(LegacyExportService::ORREC_FIELDS, 0);
                $diff = array_keys(array_diff_assoc(array_combine($names, explode("\x1F", $rec2['raw'])),
                    array_combine($names, explode("\x1F", $H[$key]['raw']))));
                if ($rec2['deleted'] !== $H[$key]['deleted']) {
                    $diff[] = 'deleted mark';
                }
                if ($H[$key]['repeated'] !== 'in_file') {
                    $H[$key]['repeated'] = $diff ? 'differs' : 'identical';
                    $diff ? $stats['repeated_differs']++ : $stats['repeated_identical']++;
                    if ($diff) {
                        $dupDiff[$key] = $diff;
                    }
                }
            }
            unset($pick);
        }

        // 2. Lines, by OR number, in file order.
        $L = [];
        $LR = [];
        $lineStats = ['rows' => 0, 'deleted' => 0, 'padding' => 0, 'orphan' => 0, 'orphan_total' => 0.0];
        $r = new DbfReader("$dir/{$tables['details']['file']}");
        foreach ($r->records() as $rec) {
            $lineStats['rows']++;
            if ($rec['deleted']) {
                $lineStats['deleted']++;

                continue;
            }
            $or = trim($rec['raw']['ORNO']);
            if (! isset($H[$or])) {
                $amt = (float) trim($rec['raw']['AMOUNT']);
                if (trim($rec['raw']['CODE']) !== '' || $amt != 0.0) {
                    $lineStats['orphan']++;
                    $lineStats['orphan_total'] += $amt;
                }

                continue;
            }
            // Blank padding rows (the legacy form saves ten) are only counted.
            if (trim($rec['raw']['CODE']) === '' && trim($rec['raw']['NATURE']) === '' && trim($rec['raw']['DESCRIPT']) === ''
                && (float) trim($rec['raw']['AMOUNT']) == 0.0) {
                $lineStats['padding']++;

                continue;
            }
            $L[$or][] = LegacyImportRules::line($rec['raw']);
            $LR[$or][] = implode("\x1F", array_map('trim', $rec['raw']));
        }

        // 3. What URRS already holds.
        $existing = [];
        foreach ($this->db->query('SELECT h.or_no, h.or_date, h.fund_no, h.total, h.payor, h.is_cancelled, r.fingerprint
                                     FROM or_headers h LEFT JOIN legacy_import_records r ON r.header_id = h.id WHERE h.office_id <=> '.self::office()) as $x) {
            $existing[(string) $x['or_no']] = $x + ['imported_fp' => $x['fingerprint']];
        }
        $codes = [];
        foreach ($this->db->query('SELECT fund_no, code FROM account_codes') as $x) {
            $codes[$x['fund_no'].'|'.$x['code']] = true;
        }
        $ranges = array_map(fn ($x) => [$x['range_start'], $x['range_end'], (bool) $x['is_active']],
            $this->db->query('SELECT range_start, range_end, is_active FROM or_number_ranges WHERE office_id <=> '.self::office())->fetchAll(PDO::FETCH_ASSOC));
        $fundMap = $b['mapping']['funds'] ?? [];
        $fundDesc = $this->db->query('SELECT fund_no, fund_desc FROM funds')->fetchAll(PDO::FETCH_KEY_PAIR);

        // 4. Sort and stage.
        $this->db->prepare('DELETE FROM legacy_import_staging WHERE batch_id = ?')->execute([$b['id']]);
        $ins = null;
        $rows = [];
        $sum = $this->emptySummary();
        $sum['lines'] = $lineStats;
        $sum['headers'] = $stats;
        $flush = function () use (&$rows) {
            if (! $rows) {
                return;
            }
            $ph = implode(',', array_fill(0, count($rows), '('.implode(',', array_fill(0, 17, '?')).')'));
            $this->db->prepare("INSERT INTO legacy_import_staging (batch_id, or_no, source_table, source_recno, fingerprint, or_date, fund_no, total,
                line_total, line_count, cancelled, header, detail_lines, category, reasons, notes, can_import) VALUES $ph")
                ->execute(array_merge(...$rows));
            $rows = [];
        };
        $this->db->beginTransaction();
        try {
            foreach ($H as $key => $x) {
                $h = $x['h'];
                $or = (string) $key;
                $built = LegacyImportRules::buildLines($L[$or] ?? []);
                $fp = LegacyImportRules::fingerprint($x['raw'], $LR[$or] ?? []);
                $cls = LegacyImportRules::classify($h, $built, [
                    'cutoff' => $cutoff, 'start' => $startDate, 'deleted' => $x['deleted'], 'fund_map' => $fundMap, 'codes' => $codes,
                    'existing' => $existing, 'ranges' => $ranges, 'repeated' => $x['repeated'], 'fingerprint' => $fp,
                ]);
                $note = '';
                if (in_array('in_urrs', $cls['reasons'], true)) {
                    $e = $existing[$h['or_no']];
                    $d = [];
                    if ($e['or_date'] !== $h['or_date']) {
                        $d[] = 'date';
                    }
                    if ($e['fund_no'] !== ($fundMap[$h['fund_no']] ?? $h['fund_no'])) {
                        $d[] = 'fund';
                    }
                    if (round((float) $e['total'], 2) !== $h['total']) {
                        $d[] = 'total';
                    }
                    if (trim((string) $e['payor']) !== $h['payor']) {
                        $d[] = 'payor';
                    }
                    if ((bool) $e['is_cancelled'] !== $h['cancelled']) {
                        $d[] = 'cancellation';
                    }
                    $note = $d ? 'URRS has this OR number with a different '.implode(', ', $d).'.' : 'URRS has this OR number with the same date, fund, total and payor.';
                    if (! empty($e['imported_fp'])) {
                        $note .= ' It was imported by an earlier batch from a different source record.';
                    }
                } elseif (isset($dupDiff[$or])) {
                    $note = 'The archived header differs in '.implode(', ', array_map('strtolower', $dupDiff[$or])).'; the current file is used.';
                }
                $mapped = $fundMap[$h['fund_no']] ?? null;
                $header = $h;
                unset($header['problems']);
                $header['source_fund_no'] = $h['fund_no'];
                $header['source_fund_desc'] = $h['fund_desc'];
                $header['fund_no'] = $mapped ?? $h['fund_no'];
                $header['fund_desc'] = $mapped !== null ? ($fundDesc[$mapped] ?? $h['fund_desc']) : $h['fund_desc'];
                $lines = array_map(function ($l) {
                    unset($l['or_date'], $l['fund_no']);

                    return $l;
                }, $built['lines']);
                $lineTotal = round(array_sum(array_column($built['lines'], 'amount')), 2);
                $rows[] = [$b['id'], mb_substr($or, 0, 10), $x['src'], $x['recno'], $fp, $h['or_date'], mb_substr($header['fund_no'], 0, 5), $h['total'],
                    $lineTotal, count($lines), $h['cancelled'] ? 1 : 0, json_encode($header, JSON_UNESCAPED_UNICODE),
                    json_encode($lines, JSON_UNESCAPED_UNICODE), $cls['category'], implode(',', array_merge($cls['reasons'], $cls['notes'])),
                    mb_substr($note, 0, 500), $cls['can_import'] ? 1 : 0];
                if (count($rows) >= 300) {
                    $flush();
                }
                $this->tally($sum, $cls, $h, $header, $built, $lineTotal);
                if ($cls['category'] === 'eligible') {
                    $sum['first_eligible'] = min($sum['first_eligible'] ?? $h['or_date'], $h['or_date']);
                }
                // The latest eligible date of the source, also when it is before the starting date.
                if (LegacyImportRules::eligibleButForStart($cls)) {
                    $sum['latest_eligible'] = max($sum['latest_eligible'] ?? $h['or_date'], $h['or_date']);
                }
                unset($L[$or], $LR[$or]);
            }
            $flush();
            $sum['padding_rows'] = $lineStats['padding'];
            $sum['cutoff'] = $cutoff;
            $sum['start_date'] = $startDate;
            $this->db->prepare("UPDATE legacy_import_batches SET status = 'staged', cutoff_date = ?, summary = ?, staged_at = NOW(), error_message = NULL".(self::hasCounts($this->db) ? ',
                    n_examined = ?, n_eligible = ?, n_review = ?, n_excluded = ?, n_rejected = ?, n_duplicates = ?' : '').' WHERE id = ?')
                ->execute(array_merge([$cutoff, json_encode($sum)], self::hasCounts($this->db) ? [(int) $sum['source_receipts'],
                    (int) $sum['categories']['eligible'], (int) $sum['categories']['review'], (int) $sum['categories']['excluded'], (int) $sum['categories']['rejected'],
                    (int) ($sum['reasons']['in_urrs'] ?? 0) + (int) ($sum['reasons']['already_imported'] ?? 0) + (int) ($sum['reasons']['repeated_in_file'] ?? 0)
                    + (int) ($sum['headers']['repeated_identical'] ?? 0) + (int) ($sum['headers']['repeated_differs'] ?? 0)] : [], [$b['id']]));
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        (new AuditService)->log('legacy_import_validate', 'legacy_import_batches', $b['batch_code'], null,
            ['start_date' => $startDate, 'latest_eligible' => $sum['latest_eligible'], 'cutoff' => $cutoff, 'categories' => $sum['categories'], 'reasons' => $sum['reasons']]);

        return $sum;
    }

    private function emptySummary(): array
    {
        return ['categories' => ['eligible' => 0, 'review' => 0, 'excluded' => 0, 'rejected' => 0], 'reasons' => [], 'notes' => [],
            'eligible_total' => 0.0, 'eligible_lines' => 0, 'review_total' => 0.0, 'by_fund' => [], 'by_year' => [],
            'unclassified_lines' => 0, 'unclassified_amount' => 0.0, 'padding_rows' => 0, 'merged_rows' => 0,
            'source_receipts' => 0, 'source_total' => 0.0, 'min_date' => null, 'max_date' => null,
            'start_date' => null, 'first_eligible' => null, 'latest_eligible' => null];
    }

    private function tally(array &$s, array $cls, array $h, array $header, array $built, float $lineTotal): void
    {
        $s['source_receipts']++;
        $s['categories'][$cls['category']]++;
        foreach ($cls['reasons'] as $r) {
            if (LegacyImportRules::REASONS[$r][0] === $cls['category']) {
                $s['reasons'][$r] = ($s['reasons'][$r] ?? 0) + 1;
            }
        }
        foreach ($cls['notes'] as $n) {
            $s['notes'][$n] = ($s['notes'][$n] ?? 0) + 1;
        }
        $s['padding_rows'] += $built['padding'];
        $s['merged_rows'] += $built['merged'];
        $live = $h['cancelled'] ? 0.0 : $h['total'];
        $s['source_total'] += $live;
        if ($h['or_date']) {
            $s['min_date'] = min($s['min_date'] ?? $h['or_date'], $h['or_date']);
            $s['max_date'] = max($s['max_date'] ?? $h['or_date'], $h['or_date']);
        }
        if ($cls['category'] === 'eligible' || $cls['category'] === 'review') {
            $s[$cls['category'] === 'eligible' ? 'eligible_total' : 'review_total'] += $live;
            if ($cls['category'] === 'eligible') {
                $s['eligible_lines'] += count($built['lines']);
                $f = $header['fund_no'];
                $y = substr((string) $h['or_date'], 0, 4);
                $s['by_fund'][$f]['n'] = ($s['by_fund'][$f]['n'] ?? 0) + 1;
                $s['by_fund'][$f]['total'] = round(($s['by_fund'][$f]['total'] ?? 0) + $live, 2);
                $s['by_year'][$y]['n'] = ($s['by_year'][$y]['n'] ?? 0) + 1;
                $s['by_year'][$y]['total'] = round(($s['by_year'][$y]['total'] ?? 0) + $live, 2);
            }
            // Eligible and review receipts: every receipt that may be imported.
            foreach ($built['lines'] as $l) {
                if ($l['unclassified']) {
                    $s['unclassified_lines']++;
                    $s['unclassified_amount'] = round($s['unclassified_amount'] + $l['amount'], 2);
                }
            }
        }
        foreach (['source_total', 'eligible_total', 'review_total'] as $k) {
            $s[$k] = round($s[$k], 2);
        }
        ksort($s['by_year']);
    }

    // ── Review decisions ────────────────────────────────────────────────────

    /** Decide review receipts: 'import', 'skip' or null (undecided). By ids, or every one with $reason. */
    public function decide(array $b, ?string $decision, array $ids, ?string $reason, string $by): int
    {
        if ($b['status'] !== 'staged') {
            throw new InvalidArgumentException('Decisions can be changed only before the import.');
        }
        if (! in_array($decision, ['import', 'skip', null], true)) {
            throw new InvalidArgumentException('Unknown decision.');
        }
        $where = "batch_id = ? AND category = 'review'".($decision === 'import' ? ' AND can_import = 1' : '');
        $args = [$b['id']];
        if ($reason !== null) {
            if (! isset(LegacyImportRules::REASONS[$reason])) {
                throw new InvalidArgumentException('Unknown reason.');
            }
            $where .= ' AND FIND_IN_SET(?, reasons)';
            $args[] = $reason;
        } else {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if (! $ids) {
                return 0;
            }
            $where .= ' AND id IN ('.implode(',', array_fill(0, count($ids), '?')).')';
            $args = array_merge($args, $ids);
        }
        $s = $this->db->prepare("UPDATE legacy_import_staging SET decision = ?, decided_by = ?, decided_at = IF(? IS NULL, NULL, NOW()) WHERE $where");
        $s->execute(array_merge([$decision, $decision === null ? null : $by, $decision], $args));
        $n = $s->rowCount();
        if ($n) {
            (new AuditService)->log('legacy_import_decision', 'legacy_import_batches', $b['batch_code'], null,
                ['decision' => $decision ?? 'undecided', 'receipts' => $n, 'reason' => $reason, 'ids' => $reason === null ? array_slice($ids, 0, 50) : null]);
        }

        return $n;
    }

    /** Review receipts by decision state, for the confirmation step. */
    public function reviewState(int $batchId): array
    {
        $s = $this->db->prepare("SELECT COALESCE(decision, 'undecided') d, COUNT(*) n, SUM(IF(cancelled, 0, total)) t
                                   FROM legacy_import_staging WHERE batch_id = ? AND category = 'review' GROUP BY d");
        $s->execute([$batchId]);
        $out = ['import' => [0, 0.0], 'skip' => [0, 0.0], 'undecided' => [0, 0.0]];
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['d']] = [(int) $r['n'], round((float) $r['t'], 2)];
        }

        return $out;
    }

    /**
     * One page of a batch's receipts. $decision narrows the review list:
     * 'undecided', 'import', 'skip' or '' (any).
     */
    public function stagingRows(int $batchId, string $category, string $reason, int $limit, int $offset, string $decision = ''): array
    {
        [$w, $a] = $this->stagingWhere($batchId, $category, $reason, $decision);
        // Joined on the unique (batch_id, header_id): by staging_id, which has no
        // index, every row of a 96,000-receipt batch scanned the whole manifest
        // (20 seconds per page). An imported row keeps its header_id, also after undo.
        $join = LegacyImportRollback::ready($this->db)
            ? 's.*, m.state AS m_state, m.block_reason AS m_block FROM legacy_import_staging s LEFT JOIN legacy_import_manifest m ON m.batch_id = s.batch_id AND m.header_id = s.header_id'
            : 's.*, NULL AS m_state, NULL AS m_block FROM legacy_import_staging s';
        $s = $this->db->prepare("SELECT $join WHERE $w ORDER BY s.or_date, s.or_no LIMIT ".max(1, $limit).' OFFSET '.max(0, $offset));
        $s->execute($a);

        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function stagingCount(int $batchId, string $category, string $reason, string $decision = ''): int
    {
        [$w, $a] = $this->stagingWhere($batchId, $category, $reason, $decision);
        $s = $this->db->prepare("SELECT COUNT(*) FROM legacy_import_staging s WHERE $w");
        $s->execute($a);

        return (int) $s->fetchColumn();
    }

    private function stagingWhere(int $batchId, string $category, string $reason, string $decision = ''): array
    {
        $w = 's.batch_id = ?';
        $a = [$batchId];
        if (in_array($category, ['eligible', 'review', 'excluded', 'rejected'], true)) {
            $w .= ' AND s.category = ?';
            $a[] = $category;
        }
        if ($reason !== '' && (isset(LegacyImportRules::REASONS[$reason]) || isset(LegacyImportRules::NOTES[$reason]))) {
            $w .= ' AND FIND_IN_SET(?, s.reasons)';
            $a[] = $reason;
        }
        if ($decision === 'undecided') {
            $w .= ' AND s.decision IS NULL';
        } elseif ($decision === 'import' || $decision === 'skip') {
            $w .= ' AND s.decision = ?';
            $a[] = $decision;
        }

        return [$w, $a];
    }

    /**
     * The review list by reason, for the guided review: per review reason the
     * receipts, how many are still undecided, marked Import or Skip, and
     * whether they may be imported at all. A receipt with two reasons counts
     * under both. Ordered as LegacyImportRules::REASONS.
     *
     * @return array<string, array{total:int, undecided:int, import:int, skip:int, importable:int}>
     */
    public function reviewGroups(int $batchId): array
    {
        $s = $this->db->prepare("SELECT reasons, decision, can_import FROM legacy_import_staging WHERE batch_id = ? AND category = 'review'");
        $s->execute([$batchId]);
        $g = [];
        while ($r = $s->fetch(PDO::FETCH_ASSOC)) {
            foreach (array_filter(explode(',', (string) $r['reasons'])) as $rc) {
                if ((LegacyImportRules::REASONS[$rc][0] ?? '') !== 'review') {
                    continue;
                }
                $g[$rc] ??= ['total' => 0, 'undecided' => 0, 'import' => 0, 'skip' => 0, 'importable' => 0];
                $g[$rc]['total']++;
                $g[$rc][$r['decision'] ?? 'undecided']++;
                if ((int) $r['can_import'] === 1) {
                    $g[$rc]['importable']++;
                }
            }
        }

        return array_intersect_key(array_replace(array_fill_keys(array_keys(LegacyImportRules::REASONS), null), $g), $g);
    }

    /** One staged receipt of a batch, or null. */
    public function stagingRow(int $batchId, int $id): ?array
    {
        $s = $this->db->prepare('SELECT * FROM legacy_import_staging WHERE batch_id = ? AND id = ?');
        $s->execute([$batchId, $id]);

        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ── Backup gate ─────────────────────────────────────────────────────────

    /** The newest verified backup, and whether it is recent enough to import. */
    public static function backupStatus(PDO $db): array
    {
        $hours = (int) LegacyImportArchive::limits()['backup_max_hours'];
        $job = $db->query("SELECT * FROM backup_jobs WHERE generation_status = 'success' AND deleted_at IS NULL
                             AND verification_status IN ('restore_verified', 'file_checked') ORDER BY finished_at DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (! $job) {
            return ['ok' => false, 'job' => null, 'message' => 'There is no verified backup yet. Make a backup in Backup & Restore first.'];
        }
        $age = (time() - strtotime((string) $job['finished_at'])) / 3600;
        $file = (new Backups)->path((object) $job);
        if ($file === null) {
            return ['ok' => false, 'job' => $job, 'message' => 'The newest verified backup file can no longer be found. Make a new backup first.'];
        }
        if ($age > $hours) {
            return ['ok' => false, 'job' => $job, 'message' => "The newest verified backup is older than {$hours} hours. Make a new backup first."];
        }

        return ['ok' => true, 'job' => $job, 'message' => 'A verified backup from '.date('M j, Y g:i A', strtotime((string) $job['finished_at'])).' exists.'];
    }

    // ── The import ──────────────────────────────────────────────────────────

    /** Import the eligible receipts and the review receipts marked import, in one transaction. */
    /**
     * $shownStart is the Import Starting Date on the page that asked for the
     * import. It must be the one the batch was validated with: the page may be
     * older than a validation made since with another date.
     */
    public function execute(array $b, string $by, bool $confirmed, ?string $shownStart = null): array
    {
        if ($b['status'] !== 'staged') {
            throw new InvalidArgumentException('Validate the batch first; only a validated batch can be imported.');
        }
        $start = $b['summary']['start_date'] ?? null;
        if ($start === null) {
            throw new InvalidArgumentException('This batch was validated without an Import Starting Date. Choose the date and validate it again. Nothing was imported.');
        }
        if ($shownStart !== null && $shownStart !== $start) {
            throw new InvalidArgumentException('The Import Starting Date on the page is not the one this batch was last validated with ('.date('F j, Y', strtotime($start)).'). Check the new preview, or validate again. Nothing was imported.');
        }
        if (! LegacyImportRollback::ready($this->db)) {
            throw new InvalidArgumentException('Import database/csc_or_legacy_import_rollback.sql first: every import must record exactly what it adds, so that it can be undone. Nothing was imported.');
        }
        if (! $confirmed) {
            throw new InvalidArgumentException('Tick the confirmation to import.');
        }
        $st = $this->reviewState((int) $b['id']);
        if ($st['undecided'][0] > 0) {
            throw new InvalidArgumentException("{$st['undecided'][0]} receipt(s) in the review list have no decision yet. Decide each one first.");
        }
        if ((int) ($b['summary']['categories']['eligible'] ?? 0) + $st['import'][0] === 0) {
            throw new InvalidArgumentException('There is no receipt to import from this starting date. Nothing was imported.');
        }
        if (LegacyCutoff::get() !== $b['cutoff_date']) {
            throw new InvalidArgumentException('The Legacy Cutoff Date changed after this batch was validated. Validate it again.');
        }
        $bk = self::backupStatus($this->db);
        if (! $bk['ok']) {
            throw new InvalidArgumentException($bk['message']);
        }
        if ((int) $this->db->query("SELECT GET_LOCK('".self::LOCK."', 0)")->fetchColumn() !== 1) {
            throw new InvalidArgumentException('Another legacy import is running. Try again when it has finished.');
        }
        // About 100,000 receipts can take many minutes on a slow computer. PHP's
        // time limit is restarted for every group of receipts, so the import is
        // stopped only when one group stalls, never while it is making progress.
        $step = max(1, (int) LegacyImportArchive::limits()['step_seconds']);
        $alive = fn () => @set_time_limit($step);
        $alive();
        $started = false;
        $done = false;
        // If PHP stops anyway (its time limit, a fatal error), no catch block
        // runs, only shutdown functions: undo the open transaction there and
        // record the failure, so the history does not still say "ready to import".
        register_shutdown_function(function () use (&$started, &$done, $b) {
            if ($started && ! $done) {
                $this->stoppedAbruptly($b);
            }
        });
        try {
            $this->db->beginTransaction();
            $u = $this->db->prepare("UPDATE legacy_import_batches SET status = 'importing', confirmed_by = ?, confirmed_at = NOW(), import_started_at = NOW(), backup_job_id = ? WHERE id = ? AND status = 'staged'");
            $u->execute([$by, $bk['job']['id'], $b['id']]);
            if ($u->rowCount() !== 1) {
                throw new InvalidArgumentException('This batch is no longer waiting to be imported.');
            }
            $started = true;                                 // from here a failure marks this batch failed

            // The receipts to import, in date order: their ids now, their rows one group at a time.
            $s = $this->db->prepare("SELECT id, or_no FROM legacy_import_staging WHERE batch_id = ? AND
                    (category = 'eligible' OR (category = 'review' AND decision = 'import' AND can_import = 1)) ORDER BY or_date, or_no");
            $s->execute([$b['id']]);
            $todo = $s->fetchAll(PDO::FETCH_KEY_PAIR);           // staging id => OR number

            // URRS may have changed since the dry run.
            foreach (array_chunk(array_map('strval', array_values($todo)), 500) as $chunk) {
                $q = $this->db->prepare('SELECT or_no FROM or_headers WHERE office_id <=> '.self::office().' AND or_no IN ('.implode(',', array_fill(0, count($chunk), '?')).')');
                $q->execute($chunk);
                $hit = $q->fetchAll(PDO::FETCH_COLUMN);
                if ($hit) {
                    throw new InvalidArgumentException(count($hit).' of these OR numbers are now in URRS (for example '.$hit[0].'). Validate the batch again.');
                }
            }
            $active = $this->db->query('SELECT range_start, range_end FROM or_number_ranges WHERE is_active = 1 AND office_id <=> '.self::office())->fetchAll(PDO::FETCH_NUM);
            foreach ($todo as $orNo) {
                $orNo = (string) $orNo;
                foreach ($active as [$a, $z]) {
                    $z = $z ?: str_repeat('9', strlen($a));
                    if (ctype_digit($orNo) && strlen($orNo) === strlen($a) && $orNo >= $a && $orNo <= $z) {
                        throw new InvalidArgumentException("OR {$orNo} is inside the active OR number range. Validate the batch again.");
                    }
                }
            }

            $manLines = [];
            $flushLines = function () use (&$manLines, $b) {
                foreach (array_chunk($manLines, 500) as $chunk) {
                    $this->db->prepare('INSERT INTO legacy_import_manifest_lines (item_id, manifest_id, batch_id) VALUES '.implode(',', array_fill(0, count($chunk), '(?,?,?)')))
                        ->execute(array_merge(...array_map(fn ($x) => [$x[0], $x[1], $b['id']], $chunk)));
                }
                $manLines = [];
            };
            // Written one group of receipts at a time, a few statements per group:
            // one statement per row made about 500,000 round trips for 96,000
            // receipts, which a slow computer could not finish in 30 minutes.
            $this->db->exec('SET SESSION group_concat_max_len = 1048576');
            $n = 0;
            $lines = 0;
            $total = 0.0;
            $lineSum = 0.0;
            foreach (array_chunk(array_keys($todo), self::IMPORT_GROUP) as $ids) {
                $alive();
                $q = $this->db->prepare('SELECT * FROM legacy_import_staging WHERE id IN ('.self::marks(count($ids)).')');
                $q->execute($ids);
                $byId = [];
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $byId[(int) $r['id']] = $r;
                }
                $group = [];
                foreach ($ids as $sid) {
                    $r = $byId[(int) $sid];
                    $h = json_decode($r['header'], true);
                    $tt = (int) $h['trans_type'];
                    $group[] = ['r' => $r, 'h' => $h, 'or' => (string) $r['or_no'], 'lines' => json_decode($r['detail_lines'], true), 'head' => [
                        $r['or_no'], $h['or_date'], $h['or_date'], $h['agency'] !== '' ? mb_substr($h['agency'], 0, 40) : 'CIVIL SERVICE COMMISSION',
                        mb_substr($h['payor'], 0, 100), $h['fund_no'], mb_substr($h['fund_desc'], 0, 75), $h['total'], $tt,
                        $tt === 2 ? mb_substr($h['chk_bank'], 0, 10) : null, $tt === 2 ? mb_substr($h['chk_no'], 0, 15) : null, $tt === 2 ? $h['chk_date'] : null,
                        $tt === 3 ? mb_substr($h['mo_no'], 0, 15) : null, $tt === 3 ? $h['mo_date'] : null, mb_substr($h['col_off'], 0, 100),
                        $h['cancelled'] ? 1 : 0, $h['cancelled'] ? 'Cancelled in the legacy system' : null, $by]];
                }

                // 1. The receipts, then their ids by OR number (unique in URRS).
                $this->insertRows('or_headers', self::HEADER_COLS, array_column($group, 'head'));
                $hid = $this->pairs('SELECT or_no, id FROM or_headers WHERE office_id <=> '.self::office().' AND or_no IN (%s)', array_column($group, 'or'));
                foreach ($group as $g) {
                    if (! isset($hid[$g['or']])) {
                        throw new RuntimeException("OR {$g['or']} was not written. Nothing was imported.");
                    }
                }

                // 2. Their lines, in the order read; then each receipt's line ids, in that order.
                $items = [];
                foreach ($group as $g) {
                    $h = $g['h'];
                    foreach ($g['lines'] as $l) {
                        $items[] = [$hid[$g['or']], $g['or'], $h['or_date'], $h['fund_no'], mb_substr($h['fund_desc'], 0, 75), mb_substr($l['code'], 0, 20),
                            mb_substr($l['nature'], 0, 75), $l['descript'] !== '' ? $l['descript'] : null, $l['amount'], $l['cancelled'] ? 1 : 0, 'user'];
                        $lines++;
                        if (! $h['cancelled']) {
                            $lineSum += $l['amount'];
                        }
                    }
                }
                foreach (array_chunk($items, 1000) as $chunk) {
                    $this->insertRows('or_items', self::ITEM_COLS, $chunk);
                }
                $itemIds = [];
                $q = $this->db->prepare('SELECT header_id, id FROM or_items WHERE header_id IN ('.self::marks(count($hid)).') ORDER BY id');
                $q->execute(array_values($hid));
                foreach ($q->fetchAll(PDO::FETCH_NUM) as [$h_id, $i_id]) {
                    $itemIds[(int) $h_id][] = (int) $i_id;
                }
                foreach ($group as $g) {
                    if (count($itemIds[$hid[$g['or']]] ?? []) !== count($g['lines'])) {
                        throw new RuntimeException("The lines of OR {$g['or']} were not all written. Nothing was imported.");
                    }
                }

                // 3. The import marks, and the manifest: exactly which rows this import created.
                $this->insertRows('legacy_import_records', ['header_id', 'batch_id', 'or_no', 'fingerprint'],
                    array_map(fn ($g) => [$hid[$g['or']], $b['id'], $g['or'], $g['r']['fingerprint']], $group));
                $this->insertRows('legacy_import_manifest', ['batch_id', 'staging_id', 'header_id', 'or_no', 'source_table', 'source_recno', 'line_count'],
                    array_map(fn ($g) => [$b['id'], $g['r']['id'], $hid[$g['or']], $g['or'], $g['r']['source_table'], $g['r']['source_recno'], count($g['lines'])], $group));
                $mid = $this->pairs('SELECT header_id, id FROM legacy_import_manifest WHERE batch_id = '.(int) $b['id'].' AND header_id IN (%s)', array_values($hid));
                foreach ($group as $g) {
                    foreach ($itemIds[$hid[$g['or']]] ?? [] as $iid) {
                        $manLines[] = [$iid, $mid[$hid[$g['or']]]];
                    }
                }
                $flushLines();
                // Each receipt as imported, so that an undo can tell whether it was changed since.
                $this->db->prepare('UPDATE legacy_import_manifest m JOIN or_headers h ON h.id = m.header_id SET m.post_hash = '.LegacyImportRollback::HASH_SQL
                    .' WHERE m.batch_id = ? AND m.id IN ('.self::marks(count($mid)).')')->execute(array_merge([$b['id']], array_values($mid)));

                // 4. The staging rows point at what they became.
                $this->db->prepare("UPDATE legacy_import_staging SET outcome = 'imported', header_id = CASE id ".implode(' ', array_fill(0, count($group), 'WHEN ? THEN ?'))
                    .' END WHERE batch_id = ? AND id IN ('.self::marks(count($group)).')')
                    ->execute(array_merge(array_merge(...array_map(fn ($g) => [$g['r']['id'], $hid[$g['or']]], $group)), [$b['id']], array_column(array_column($group, 'r'), 'id')));

                foreach ($group as $g) {
                    $n++;
                    if (! $g['h']['cancelled']) {
                        $total += (float) $g['h']['total'];
                    }
                }
            }
            $alive();
            $this->db->prepare("UPDATE legacy_import_staging SET outcome = 'skipped' WHERE batch_id = ? AND category = 'review' AND decision = 'skip'")->execute([$b['id']]);

            // Verify what the database now holds for this batch.
            $v = $this->db->prepare('SELECT COUNT(*), COALESCE(SUM(IF(h.is_cancelled, 0, h.total)), 0) FROM or_headers h JOIN legacy_import_records r ON r.header_id = h.id WHERE r.batch_id = ?');
            $v->execute([$b['id']]);
            [$dbN, $dbT] = $v->fetch(PDO::FETCH_NUM);
            $vl = $this->db->prepare('SELECT COUNT(*), COALESCE(SUM(IF(i.is_cancelled, 0, i.amount)), 0) FROM or_items i JOIN legacy_import_records r ON r.header_id = i.header_id WHERE r.batch_id = ?');
            $vl->execute([$b['id']]);
            [$dbL, $dbLT] = $vl->fetch(PDO::FETCH_NUM);
            $vm = $this->db->prepare('SELECT (SELECT COUNT(*) FROM legacy_import_manifest WHERE batch_id = ? AND post_hash IS NOT NULL), (SELECT COUNT(*) FROM legacy_import_manifest_lines WHERE batch_id = ?)');
            $vm->execute([$b['id'], $b['id']]);
            [$manN, $manL] = $vm->fetch(PDO::FETCH_NUM);
            if ((int) $dbN !== $n || (int) $dbL !== $lines || round((float) $dbT, 2) !== round($total, 2) || round((float) $dbLT, 2) !== round($lineSum, 2)
                || (int) $manN !== $n || (int) $manL !== $lines) {
                throw new RuntimeException('The receipts written do not match the receipts read. Nothing was imported.');
            }
            $result = ['imported' => $n, 'lines' => $lines, 'total' => round($total, 2), 'line_total' => round($lineSum, 2),
                'skipped' => $st['skip'][0], 'skipped_total' => $st['skip'][1], 'by_fund' => [], 'by_year' => []];
            $q = $this->db->prepare('SELECT h.fund_no, YEAR(h.or_date) y, COUNT(*) n, SUM(IF(h.is_cancelled, 0, h.total)) t FROM or_headers h
                                       JOIN legacy_import_records r ON r.header_id = h.id WHERE r.batch_id = ? GROUP BY h.fund_no, y');
            $q->execute([$b['id']]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $x) {
                $result['by_fund'][$x['fund_no']]['n'] = ($result['by_fund'][$x['fund_no']]['n'] ?? 0) + (int) $x['n'];
                $result['by_fund'][$x['fund_no']]['total'] = round(($result['by_fund'][$x['fund_no']]['total'] ?? 0) + (float) $x['t'], 2);
                $result['by_year'][$x['y']]['n'] = ($result['by_year'][$x['y']]['n'] ?? 0) + (int) $x['n'];
                $result['by_year'][$x['y']]['total'] = round(($result['by_year'][$x['y']]['total'] ?? 0) + (float) $x['t'], 2);
            }
            ksort($result['by_year']);
            ksort($result['by_fund']);
            $sum = $b['summary'];
            $sum['result'] = $result;
            $this->db->prepare("UPDATE legacy_import_batches SET status = 'completed', completed_at = NOW(), summary = ?, n_imported = ?, n_imported_lines = ?, n_skipped = ?,
                    rollback_status = 'none', failed_at = NULL, failed_stage = NULL WHERE id = ?")->execute([json_encode($sum), $n, $lines, (int) $st['skip'][0], $b['id']]);
            $this->db->commit();
            $done = true;
        } catch (Throwable $e) {
            $done = true;                                    // handled here, not by the shutdown function
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $msg = UserFacingError::isUserMessage($e) ? $e->getMessage() : 'The import stopped because of a system problem.';
            if ($started) {
                // The rollback put the batch back to 'staged'; record that this attempt failed.
                $this->db->prepare("UPDATE legacy_import_batches SET status = 'failed', error_message = ?, failed_at = NOW(), failed_stage = 'import' WHERE id = ?")
                    ->execute([mb_substr($msg.' Nothing was imported.', 0, 500), $b['id']]);
            }
            if (! UserFacingError::isUserMessage($e)) {
                Log::error('Legacy import '.$b['batch_code'].' failed: '.$e->getMessage());
            }
            (new AuditService)->log('legacy_import_failed', 'legacy_import_batches', $b['batch_code'], null, ['message' => $msg]);
            throw $e instanceof InvalidArgumentException ? $e : new RuntimeException($msg.' Nothing was imported; the batch can be validated and imported again.');
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        }
        (new AuditService)->log('legacy_import_complete', 'legacy_import_batches', $b['batch_code'], null,
            ['start_date' => $start, 'imported' => $result['imported'], 'lines' => $result['lines'], 'total' => $result['total'], 'skipped' => $result['skipped'], 'backup_job' => $bk['job']['id']]);

        return $result;
    }

    /** Receipts Import writes per group (a few statements per group, not six per receipt). */
    private const IMPORT_GROUP = 500;

    private const HEADER_COLS = ['or_no', 'or_date', 'or_date_original', 'agency', 'payor', 'fund_no', 'fund_desc', 'total', 'trans_type',
        'chk_bank', 'chk_no', 'chk_date', 'mo_no', 'mo_date', 'col_off', 'is_cancelled', 'cancel_reason', 'created_by'];

    private const ITEM_COLS = ['header_id', 'or_no', 'or_date', 'fund_no', 'fund_desc', 'code', 'nature', 'descript', 'amount', 'is_cancelled', 'origin'];

    /** The importing person's office as a SQL literal (an integer or NULL), so a query can match only that office's rows. */
    private static function office(): string
    {
        return (string) (OfficeScope::ownerId() ?? 'NULL');
    }

    /** "?,?,?" for $n values, or "(?,?),(?,?)" for $n rows of $cols values. */
    private static function marks(int $n, int $cols = 1): string
    {
        $one = $cols === 1 ? '?' : '('.implode(',', array_fill(0, $cols, '?')).')';

        return implode(',', array_fill(0, $n, $one));
    }

    /** One INSERT for many rows; each row lists its values in $cols order. */
    private function insertRows(string $table, array $cols, array $rows): void
    {
        if (! $rows) {
            return;
        }
        if (in_array($table, ['or_headers', 'or_items'], true)) {
            $cols[] = 'office_id';
            $rows = array_map(fn ($row) => [...array_values($row), OfficeScope::ownerId()], $rows);
        }
        $this->db->prepare("INSERT INTO $table (".implode(', ', $cols).') VALUES '.self::marks(count($rows), count($cols)))
            ->execute(array_merge(...array_map('array_values', $rows)));
    }

    /** key => value pairs from $sql, whose %s is filled with one placeholder per value. */
    private function pairs(string $sql, array $values): array
    {
        if (! $values) {
            return [];
        }
        $q = $this->db->prepare(sprintf($sql, self::marks(count($values))));
        $q->execute(array_values($values));

        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * PHP stopped Import before it finished (its time limit, or a fatal error),
     * so no catch block ran. Called from a shutdown function: undo the open
     * transaction and record the failure, so that the history says "failed"
     * instead of still offering the batch as ready to import.
     */
    private function stoppedAbruptly(array $b): void
    {
        @set_time_limit(0);                                  // the rollback itself must be allowed to finish
        $err = error_get_last();
        $msg = $err && str_contains((string) $err['message'], 'Maximum execution time')
            ? 'The import was stopped because it took longer than this computer allows. Nothing was imported. '
              .'If it stops again, ask the system administrator to give MySQL more memory (Installation Guide, Part B step 9).'
            : 'The import stopped because of a system problem. Nothing was imported.';
        try {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->db->prepare("UPDATE legacy_import_batches SET status = 'failed', error_message = ?, failed_at = NOW(), failed_stage = 'import' WHERE id = ?")
                ->execute([$msg, $b['id']]);
            Log::error('Legacy import '.$b['batch_code'].' was stopped before it finished: '.($err['message'] ?? 'no PHP error recorded'));
            (new AuditService)->log('legacy_import_failed', 'legacy_import_batches', $b['batch_code'], null, ['message' => $msg]);
            $this->db->query("SELECT RELEASE_LOCK('".self::LOCK."')");
        } catch (Throwable $e) {
            Log::error('Legacy import '.$b['batch_code'].': the stop could not be recorded: '.$e->getMessage());
        }
    }

    /** Stop a batch before it is imported. */
    public function cancel(array $b, string $by): void
    {
        if (! in_array($b['status'], ['uploaded', 'inspected', 'mapped', 'staged', 'failed'], true)) {
            throw new InvalidArgumentException('This batch can no longer be cancelled.');
        }
        $this->db->prepare("UPDATE legacy_import_batches SET status = 'cancelled' WHERE id = ?")->execute([$b['id']]);
        $this->db->prepare('DELETE FROM legacy_import_staging WHERE batch_id = ?')->execute([$b['id']]);
        $this->deleteFiles($b);
        (new AuditService)->log('legacy_import_cancel', 'legacy_import_batches', $b['batch_code'], null, null);
    }

    /** Remove the uploaded and extracted files of a batch (its records stay). */
    public function deleteFiles(array $b): void
    {
        $dir = $this->dir($b['batch_code']);
        if (is_dir($dir)) {
            foreach (glob("$dir/*") ?: [] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($dir);
        }
        $this->db->prepare('UPDATE legacy_import_batches SET files_deleted_at = NOW() WHERE id = ? AND files_deleted_at IS NULL')->execute([$b['id']]);
    }

    /** Remove the files of batches that ended more than the retention period ago. */
    public function cleanup(): void
    {
        $days = (int) LegacyImportArchive::limits()['retention_days'];
        $s = $this->db->prepare("SELECT id, batch_code FROM legacy_import_batches WHERE files_deleted_at IS NULL
                                   AND status IN ('completed','cancelled','undone','failed') AND updated_at < NOW() - INTERVAL ? DAY");
        $s->execute([$days]);
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $this->deleteFiles($b);
        }
    }
}
