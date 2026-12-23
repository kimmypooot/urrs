<?php

namespace App\Services\Backup;

use App\Exceptions\RestoreRefused;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** A backup file about to be restored: what in it would run, and which receipts of today are not in it. */
final class RestoreFile
{
    private const RECEIPT = ['id', 'office_id', 'or_no', 'or_date', 'payor', 'fund_no', 'total', 'is_cancelled', 'created_by', 'updated_at'];

    /** What makes a receipt a changed one. */
    private const COMPARED = ['or_date', 'payor', 'fund_no', 'total', 'is_cancelled', 'updated_at'];

    /** Records compared by number only. */
    private const COUNTED = ['or_headers' => 'Receipts', 'collection_deposits' => 'Deposits', 'collection_remarks' => 'Remarks', 'or_number_ranges' => 'OR number ranges', 'dcar_reports' => 'Saved DCARs', 'raaf_reports' => 'Saved RAAFs', 'audit_log' => 'Audit Log entries'];

    /** @param  list<string>  $plan  the statements that would run */
    private function __construct(private string $sql, public readonly array $plan, public readonly int $skipped) {}

    /**
     * Reads the whole file and refuses it unless every statement is one URRS writes itself: MySQL commits
     * DDL at once, so refusing to start is the only reliable safeguard. User accounts only when asked for.
     */
    public static function read(string $path, string $name, bool $includeUsers): self
    {
        $raw = (string) @file_get_contents($path);
        $sql = str_ends_with(strtolower($name), '.gz') ? @gzdecode($raw) : $raw;
        if ($sql === false || strlen($sql) < 100) {
            throw new RestoreRefused('The backup file is empty or unreadable.');
        }

        $tables = RestoreGate::knownTables();
        $plan = $errors = [];
        $skipped = 0;
        foreach (SqlDump::statements($sql) as $i => $stmt) {
            $c = SqlDump::classify($stmt, $tables);
            if ($c['kind'] === 'reject') {
                if (count($errors) < 8) {
                    $errors[] = 'statement '.($i + 1).' — '.$c['reason'];
                }

                continue;
            }
            if ($c['table'] === 'users' && ! $includeUsers) {
                $skipped++;

                continue;
            }
            $plan[] = $stmt;
        }
        if ($errors) {
            Log::warning('Restore refused for '.$name.' — '.implode(' | ', $errors));

            throw new RestoreRefused('Restore aborted and nothing was changed. This file contains statements the system will not execute: '.implode('; ', $errors).'.');
        }
        if (! $plan) {
            throw new RestoreRefused('Nothing to restore: the file contained no applicable statements.');
        }

        return new self($sql, $plan, $skipped);
    }

    /** When the backup was made, as its first lines say. */
    public function madeAt(): ?string
    {
        return preg_match('/^-- Generated : (\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)/m', substr($this->sql, 0, 1000), $m) ? $m[1] : null;
    }

    /** Runs the statements, one by one. $done counts them, also when one fails. */
    public function run(int &$done): void
    {
        $pdo = DB::connection()->getPdo();
        $mode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($this->plan as $stmt) {
                $pdo->exec($stmt);
                $done++;
            }
        } finally {
            // Also after a lost connection, where these fail too and would hide why.
            rescue(function () use ($pdo, $mode) {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
                $pdo->exec('SET SESSION sql_mode = '.$pdo->quote((string) $mode));
            }, report: false);
        }
    }

    /**
     * The receipts a restore would undo: `missing` were made after the backup, `changed` are different in
     * it (as they are now), `deleted` are still in it (as they are there). Changes nothing.
     *
     * @return array{missing: list<array<string,mixed>>, changed: list<array<string,mixed>>, deleted: list<array<string,mixed>>}
     */
    public function receipts(): array
    {
        $out = ['missing' => [], 'changed' => [], 'deleted' => []];
        // A file that does not replace the receipts undoes none.
        if (! ($then = $this->receiptsInFile())) {
            return $out;
        }
        [$columns, $then] = $then;
        $key = fn (object $r) => (in_array('office_id', $columns, true) ? $r->office_id.'|' : '').$r->or_no;
        $then = $then->keyBy($key);
        $compared = array_intersect(self::COMPARED, $columns);

        foreach (DB::table('or_headers')->where('is_deleted', 0)->orderBy('or_no')->get(self::RECEIPT) as $now) {
            $was = $then->pull($key($now));
            if ($was === null) {
                $out['missing'][] = (array) $now;
            } elseif (array_filter($compared, fn ($c) => (string) $now->$c !== (string) $was->$c)) {
                $out['changed'][] = (array) $now;
            }
        }
        $blank = array_fill_keys(self::RECEIPT, null);
        $out['deleted'] = $then->map(fn (object $r) => (array) $r + $blank)->values()->all();

        return $out;
    }

    /** @return list<array{label: string, now: int, then: int}> the records there are now and in the backup */
    public function counts(): array
    {
        preg_match_all('/^-- rows: (\w+)=(\d+)\s*$/m', $this->sql, $m);
        $then = array_combine($m[1], array_map('intval', $m[2]));

        return collect(self::COUNTED)->filter(fn ($label, $table) => isset($then[$table]))
            ->map(fn ($label, $table) => ['label' => $label, 'now' => DB::table($table)->count(), 'then' => $then[$table]])->values()->all();
    }

    /**
     * The file's receipts, read back through a temporary table that only this connection sees.
     *
     * @return array{0: list<string>, 1: Collection<int, object>}|null
     */
    private function receiptsInFile(): ?array
    {
        $create = null;
        $inserts = [];
        foreach ($this->plan as $stmt) {
            if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?or_headers`?\s*\(/i', $stmt, $m)) {
                // A temporary table takes no foreign keys.
                $body = preg_replace('/,\s*CONSTRAINT `[^`]+` FOREIGN KEY [^\n]*?(?=,?\s*\n)/', '', substr($stmt, strlen($m[0])));
                $create = 'CREATE TEMPORARY TABLE `restore_check` ('.$body;
            } elseif (preg_match('/^INSERT\s+(?:IGNORE\s+)?INTO\s+`?or_headers`?/i', $stmt, $m)) {
                $inserts[] = 'INSERT INTO `restore_check`'.substr($stmt, strlen($m[0]));
            }
        }
        if ($create === null) {
            return null;
        }

        $pdo = DB::connection()->getPdo();
        try {
            $pdo->exec('DROP TEMPORARY TABLE IF EXISTS `restore_check`');
            $pdo->exec($create);
            foreach ($inserts as $stmt) {
                $pdo->exec($stmt);
            }
            $columns = array_column($pdo->query('SHOW COLUMNS FROM `restore_check`')->fetchAll(\PDO::FETCH_ASSOC), 'Field');
            $rows = DB::table('restore_check')->when(in_array('is_deleted', $columns, true), fn ($q) => $q->where('is_deleted', 0))
                ->orderBy('or_no')->get(array_values(array_intersect(self::RECEIPT, $columns)));

            return [$columns, $rows];
        } catch (Throwable $e) {
            report($e);

            throw new RestoreRefused('The receipts in this backup could not be compared with those here, so it cannot be said what a restore would lose. Nothing was changed.');
        } finally {
            rescue(fn () => $pdo->exec('DROP TEMPORARY TABLE IF EXISTS `restore_check`'), report: false);
        }
    }
}
