<?php

namespace App\Services;

use App\Enums\PaymentMode;
use App\Support\OfficeScope;
use App\Support\OrNumberRange;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Data Sync: receipts, deposits and remarks for a date range as one sectioned CSV, and the reverse.
 * The format is the legacy one (sections "##SECTION,name,v1"), so packages from offices still on the
 * old system import unchanged. Importing only adds: an OR number already here is skipped, never changed.
 */
final class DataSync
{
    private const HEADER_COLS = ['or_no', 'or_date', 'or_date_original', 'or_date_modified', 'agency', 'payor', 'fund_no', 'fund_desc', 'total', 'trans_type', 'chk_bank', 'chk_no', 'chk_date', 'mo_no', 'mo_date', 'lddap_no', 'lddap_date', 'eft_source', 'eft_ref_no', 'eft_date', 'col_off', 'is_cancelled', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by', 'created_at'];

    /** Longest value each column of a receipt or its lines can hold. */
    private const WIDTHS = [
        'agency' => 40, 'payor' => 100, 'fund_desc' => 75, 'chk_bank' => 10, 'chk_no' => 15, 'mo_no' => 15, 'lddap_no' => 30, 'eft_source' => 50, 'eft_ref_no' => 50,
        'col_off' => 100, 'cancelled_by' => 64, 'cancel_reason' => 255, 'created_by' => 64, 'code' => 20, 'nature' => 75, 'descript' => 120,
    ];

    public static function csvSafe(string $v): string
    {
        return preg_match('/^\'*[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v;
    }

    public static function csvUnsafe(string $v): string
    {
        return preg_match('/^\'+[=+\-@\t\r]/', $v) === 1 ? substr($v, 1) : $v;
    }

    public static function put($h, array $fields): void
    {
        fputcsv($h, $fields, ',', '"', '\\');
    }

    public static function validDate(?string $d): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', (string) $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? (string) $d : '';
    }

    private static function validTime(string $t): bool
    {
        return self::validDate(substr($t, 0, 10)) !== '' && preg_match('/^.{10}([ T]([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?)?$/D', $t) === 1;
    }

    /** Receipts in the range, or null when there are none. */
    public function headers(string $from, string $to): array
    {
        return OfficeScope::table('or_headers')->where('is_deleted', 0)
            ->when($from, fn ($q) => $q->where('or_date', '>=', $from))->when($to, fn ($q) => $q->where('or_date', '<=', $to))
            ->orderBy('or_date')->orderBy('or_no')->get()->map(fn ($r) => (array) $r)->all();
    }

    /** Writes the package for $headers (from headers()) to an open stream. */
    public function write($out, array $headers, string $from, string $to): array
    {
        $items = [];
        foreach (array_chunk(array_column($headers, 'or_no'), 1000) as $chunk) {
            foreach (OfficeScope::table('or_items')->whereIn('or_no', $chunk)->where('is_deleted', 0)->orderBy('or_no')->orderBy('id')->get() as $i) {
                $items[$i->or_no][] = (array) $i;
            }
        }
        $deposits = OfficeScope::table('collection_deposits as cd')->join('deposit_modes as dm', 'dm.code', '=', 'cd.mode_code')->where('cd.is_deleted', 0)
            ->when($from, fn ($q) => $q->where('cd.collection_date', '>=', $from))->when($to, fn ($q) => $q->where('cd.collection_date', '<=', $to))
            ->orderBy('cd.collection_date')->orderBy('cd.fund_no')->orderBy('cd.deposit_date')->orderBy('cd.id')->select('cd.*', 'dm.label as mode_label')->get()->map(fn ($r) => (array) $r)->all();
        $meta = [];
        foreach (array_chunk(array_column($deposits, 'id'), 1000) as $chunk) {
            foreach (DB::table('deposit_metadata')->whereIn('deposit_id', $chunk)->orderBy('deposit_id')->orderBy('id')->get() as $m) {
                $meta[(int) $m->deposit_id][] = (array) $m;
            }
        }
        $remarks = OfficeScope::table('collection_remarks')->where('remarks', '<>', '')
            ->when($from, fn ($q) => $q->where('collection_date', '>=', $from))->when($to, fn ($q) => $q->where('collection_date', '<=', $to))
            ->orderBy('collection_date')->orderBy('fund_no')->get()->map(fn ($r) => (array) $r)->all();

        fwrite($out, "\xEF\xBB\xBF");
        self::put($out, ['##SECTION', 'or_headers', 'v1']);
        self::put($out, self::HEADER_COLS);
        foreach ($headers as $h) {
            self::put($out, array_map(fn ($c) => $h[$c] ?? '', self::HEADER_COLS));
        }
        self::put($out, ['##SECTION', 'or_items', 'v1']);
        self::put($out, ['or_no', 'or_date', 'fund_no', 'fund_desc', 'code', 'nature', 'descript', 'amount', 'origin']);
        foreach ($headers as $h) {
            foreach ($items[$h['or_no']] ?? [] as $i) {
                self::put($out, [$i['or_no'], $i['or_date'], $i['fund_no'], $i['fund_desc'], $i['code'], $i['nature'], $i['descript'] ?? '', $i['amount'], $i['origin'] ?? 'user']);
            }
        }
        self::put($out, ['##SECTION', 'collection_deposits', 'v1']);
        self::put($out, ['id', 'collection_date', 'fund_no', 'deposit_date', 'mode_code', 'mode_label', 'amount', 'remarks', 'created_by', 'created_at']);
        foreach ($deposits as $d) {
            self::put($out, [$d['id'], $d['collection_date'], $d['fund_no'], $d['deposit_date'], $d['mode_code'], $d['mode_label'] ?? '', $d['amount'], self::csvSafe((string) ($d['remarks'] ?? '')), $d['created_by'], $d['created_at']]);
        }
        self::put($out, ['##SECTION', 'deposit_metadata', 'v1']);
        self::put($out, ['source_deposit_id', 'meta_key', 'meta_value']);
        foreach ($meta as $depId => $rows) {
            foreach ($rows as $m) {
                self::put($out, [$depId, $m['meta_key'], $m['meta_value']]);
            }
        }
        self::put($out, ['##SECTION', 'collection_remarks', 'v1']);
        self::put($out, ['collection_date', 'fund_no', 'remarks', 'created_by', 'created_at']);
        foreach ($remarks as $r) {
            self::put($out, [$r['collection_date'], $r['fund_no'], self::csvSafe((string) $r['remarks']), $r['created_by'], $r['created_at']]);
        }

        return ['receipts' => count($headers), 'deposits' => count($deposits)];
    }

    /** Reads sectioned CSV rows: yields [section, line number, assoc row]. */
    public static function rows($handle): \Generator
    {
        $section = null;
        $map = [];
        $n = 0;
        while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            $n++;
            if (! array_filter($row, fn ($v) => $v !== '' && $v !== null)) {
                continue;
            }
            if (($row[0] ?? '') === '##SECTION') {
                [$section, $map] = [$row[1] ?? null, []];

                continue;
            }
            if ($section && ! $map) {
                $map = array_flip($row);

                continue;
            }
            if (! $section || ! $map) {
                continue;
            }
            $r = [];
            foreach ($map as $col => $idx) {
                $r[$col] = isset($row[$idx]) ? trim($row[$idx]) : '';
            }
            yield [$section, $n, $r];
        }
    }

    /** Imports a package. What passes the checks is added in one transaction: all of it or nothing. */
    public function import($handle): array
    {
        $res = ['imported' => 0, 'skipped' => 0, 'skippedList' => [], 'depositsImported' => 0, 'depositsSkipped' => 0, 'remarksImported' => 0, 'remarksSkipped' => 0, 'errors' => [], 'added' => [], 'outsideRanges' => []];
        $funds = array_flip(DB::table('funds')->pluck('fund_no')->all());
        $modes = array_flip(DB::table('deposit_modes')->pluck('code')->all());
        $headers = $lines = [];
        $depMap = [];

        DB::transaction(function () use ($handle, &$res, $funds, $modes, &$headers, &$lines, &$depMap) {
            foreach (self::rows($handle) as [$section, $line, $r]) {
                if ($section === 'or_headers') {
                    $headers[] = [$line, $r];
                } elseif ($section === 'or_items') {
                    if (($r['or_no'] ?? '') !== '') {
                        $lines[$r['or_no']][] = [$line, $r];
                    }
                } elseif ($section === 'collection_deposits' && $modes) {
                    $this->deposit($r, $line, $res, $funds, $modes, $depMap);
                } elseif ($section === 'deposit_metadata' && $modes) {
                    $local = $depMap[(int) ($r['source_deposit_id'] ?? 0)] ?? null;
                    if ($local && ($r['meta_key'] ?? '') !== '') {
                        DB::table('deposit_metadata')->insert(['deposit_id' => $local, 'meta_key' => $r['meta_key'], 'meta_value' => $r['meta_value'] ?? '']);
                    }
                } elseif ($section === 'collection_remarks') {
                    $this->remark($r, $line, $res, $funds);
                }
            }
            // Every header comes before every line, so a receipt can only be judged at the end of the file.
            $this->receipts($headers, $lines, $res, $funds);
        });

        // The active range may now have receipts inside it.
        try {
            $range = OfficeScope::table('or_number_ranges')->where('is_active', 1)->where('is_exhausted', 0)->value('id');
            $range && OrRanges::recompute((int) $range);
        } catch (Throwable $e) {
            Log::warning('Post-import range recompute failed: '.$e->getMessage());
        }

        return $res;
    }

    /**
     * Adds the receipts of a package, each with its lines or not at all. A receipt that cannot be
     * right is refused and reported; the others still arrive.
     *
     * @param  array<int, array{0: int, 1: array<string, string>}>  $headers  line number and values
     * @param  array<int|string, array<int, array{0: int, 1: array<string, string>}>>  $lines  by OR number
     */
    private function receipts(array $headers, array $lines, array &$res, array $funds): void
    {
        $times = array_count_values(array_map(fn ($h) => $h[1]['or_no'] ?? '', $headers));
        $ranges = OfficeScope::table('or_number_ranges')->get(['range_start', 'range_end']);
        $told = [];

        foreach ($headers as [$line, $r]) {
            $no = $r['or_no'] ?? '';
            if ($no === '' || isset($told[$no])) {
                continue;
            }
            $its = array_column($lines[$no] ?? [], 1);
            if (OfficeScope::table('or_headers')->where('or_no', $no)->exists()) {
                $told[$no] = true;
                $res['skipped']++;
                $res['skippedList'][] = $no;

                continue;
            }
            $why = $times[$no] > 1 ? 'is in the file more than once' : $this->refusal($r, $its, $funds);
            if ($why !== null) {
                $told[$no] = true;
                $res['errors'][] = mb_scrub("Line {$line}: OR ".mb_strimwidth($no, 0, 20, '…')." {$why} — skipped.");

                continue;
            }

            $this->add($r, $its);
            $res['imported']++;
            $res['added'][] = $no;
            if (! ctype_digit($no) || ! $ranges->contains(fn ($range) => OrNumberRange::inRange($no, $range->range_start, $range->range_end))) {
                $res['outsideRanges'][] = $no;
            }
        }

        // Never added to a receipt that is already here: an import changes nothing.
        foreach (array_diff_key($lines, $times) as $no => $orphans) {
            foreach ($orphans as [$line]) {
                $res['errors'][] = mb_scrub("Line {$line}: item for OR ".mb_strimwidth((string) $no, 0, 20, '…').' has no matching header — skipped.');
            }
        }
    }

    /**
     * Why a receipt cannot be added, or null when it can: the rules of Issue OR, and whatever the
     * database would refuse, because that would undo the whole import.
     */
    private function refusal(array $r, array $lines, array $funds): ?string
    {
        $all = [$r, ...$lines];
        if (! mb_check_encoding($all, 'UTF-8')) {
            return 'has letters that are not in UTF-8 (the file may have been saved by a spreadsheet program)';
        }
        if (! preg_match('/^[A-Za-z0-9-]{0,9}\d$/D', $r['or_no'])) {
            return 'is not a valid OR number';
        }
        if ($missing = array_filter(['or_date', 'payor', 'fund_no', 'total', 'trans_type', 'col_off', 'created_by'], fn ($f) => ($r[$f] ?? '') === '')) {
            return "is missing required field(s) '".implode("', '", $missing)."'";
        }
        foreach (['or_date', 'or_date_original', 'chk_date', 'mo_date', 'lddap_date', 'eft_date', 'cancelled_at', 'created_at'] as $f) {
            $value = $r[$f] ?? '';
            if ($value !== '' && ! (in_array($f, ['cancelled_at', 'created_at'], true) ? self::validTime($value) : self::validDate($value))) {
                return "has a {$f} that is not a real date (YYYY-MM-DD)";
            }
        }
        if (max($r['or_date'], $r['or_date_original'] ?? '') > now()->toDateString()) {
            return 'has a date after today';
        }
        if (! isset($funds[$r['fund_no']])) {
            return 'has an unknown fund';
        }
        if (! ctype_digit($r['trans_type']) || ! PaymentMode::tryFrom((int) $r['trans_type'])) {
            return 'has an unknown mode of payment';
        }
        foreach (OrService::PAYMENT_DETAILS[(int) $r['trans_type']] ?? [] as $f => $label) {
            if (($r[$f] ?? '') === '') {
                return "has no {$label}";
            }
        }
        foreach ($all as $row) {
            foreach (self::WIDTHS as $f => $width) {
                if (mb_strlen($row[$f] ?? '') > $width) {
                    return "has a {$f} that is too long (at most {$width} characters)";
                }
            }
        }

        return $this->linesRefusal($r, $lines);
    }

    private function linesRefusal(array $r, array $lines): ?string
    {
        if (! $lines) {
            return 'has no lines';
        }
        // A cancelled receipt may be for nothing; any other is for an amount.
        $isAmount = fn ($v) => preg_match('/^\d{1,13}(\.\d{1,2})?$/D', $v) && ((float) $v > 0 || ! empty($r['is_cancelled']));
        $sum = 0;
        foreach ($lines as $l) {
            if (($l['code'] ?? '') === '' || ($l['nature'] ?? '') === '') {
                return 'has a line without an account code or nature';
            }
            if (($l['fund_no'] ?? '') !== $r['fund_no'] || ($l['or_date'] ?? '') !== $r['or_date']) {
                return 'has a line of a different fund or date';
            }
            if (! $isAmount($l['amount'] ?? '')) {
                return 'has a line whose amount is not an amount';
            }
            $sum += (int) round((float) $l['amount'] * 100);
        }
        if (! $isAmount($r['total'])) {
            return 'has a total that is not an amount';
        }

        return $sum === (int) round((float) $r['total'] * 100) ? null
            : 'has a total of '.number_format((float) $r['total'], 2).', but its lines add up to '.number_format($sum / 100, 2);
    }

    private function add(array $r, array $lines): void
    {
        $null = fn ($k) => ($r[$k] ?? '') !== '' ? $r[$k] : null;
        $id = OfficeScope::table('or_headers')->insertGetId([
            'or_no' => $r['or_no'], 'office_id' => OfficeScope::ownerId(), 'or_date' => $r['or_date'], 'or_date_original' => ($r['or_date_original'] ?? '') ?: $r['or_date'], 'or_date_modified' => empty($r['or_date_modified']) ? 0 : 1,
            'agency' => ($r['agency'] ?? '') ?: 'CIVIL SERVICE COMMISSION', 'payor' => $r['payor'], 'fund_no' => $r['fund_no'], 'fund_desc' => $r['fund_desc'] ?? '', 'total' => $r['total'], 'trans_type' => (int) $r['trans_type'],
            'chk_bank' => $null('chk_bank'), 'chk_no' => $null('chk_no'), 'chk_date' => $null('chk_date'), 'mo_no' => $null('mo_no'), 'mo_date' => $null('mo_date'),
            'lddap_no' => $null('lddap_no'), 'lddap_date' => $null('lddap_date'), 'eft_source' => $null('eft_source'), 'eft_ref_no' => $null('eft_ref_no'), 'eft_date' => $null('eft_date'),
            'col_off' => $r['col_off'], 'is_cancelled' => empty($r['is_cancelled']) ? 0 : 1, 'cancelled_at' => $null('cancelled_at'), 'cancelled_by' => $null('cancelled_by'), 'cancel_reason' => $null('cancel_reason'),
            'created_by' => $r['created_by'], 'created_at' => ($r['created_at'] ?? '') ?: now(),
        ]);
        OfficeScope::table('or_items')->insert(array_map(fn ($l) => [
            'header_id' => $id, 'office_id' => OfficeScope::ownerId(), 'or_no' => $r['or_no'], 'or_date' => $l['or_date'], 'fund_no' => $l['fund_no'], 'fund_desc' => $l['fund_desc'] ?? '', 'code' => $l['code'], 'nature' => $l['nature'],
            'descript' => ($l['descript'] ?? '') ?: null, 'amount' => $l['amount'], 'origin' => ($l['origin'] ?? 'user') === 'system' ? 'system' : 'user',
        ], $lines));
    }

    private function deposit(array $r, int $line, array &$res, array $funds, array $modes, array &$depMap): void
    {
        $src = (int) ($r['id'] ?? 0);
        $depMap[$src] = null;
        [$cd, $fund, $dd, $mode, $amt] = [$r['collection_date'] ?? '', $r['fund_no'] ?? '', $r['deposit_date'] ?? '', $r['mode_code'] ?? '', $r['amount'] ?? ''];
        $why = match (true) {
            ! $cd || ! $fund || ! $dd || ! $mode || $amt === '' => 'missing required field(s)',
            ! mb_check_encoding($r, 'UTF-8') => 'has letters that are not in UTF-8',
            ! self::validDate($cd) || ! self::validDate($dd) => 'has invalid date format',
            preg_match('/^-?\d{1,10}(\.\d{1,2})?$/D', $amt) !== 1 => 'has an amount that is not an amount',
            mb_strlen(self::csvUnsafe($r['remarks'] ?? '')) > 255 => 'has remarks longer than 255 characters',
            mb_strlen($r['created_by'] ?? '') > 64 => 'has a created_by longer than 64 characters',
            ($r['created_at'] ?? '') !== '' && ! self::validTime($r['created_at']) => 'has an invalid created_at',
            ! isset($funds[$fund]) => "references unknown fund '{$fund}'",
            ! isset($modes[$mode]) => "references unknown mode '{$mode}'",
            default => null,
        };
        if ($why) {
            $res['errors'][] = mb_scrub("Line {$line}: deposit (source id={$src}) {$why} — skipped.");

            return;
        }
        if (OfficeScope::table('collection_deposits')->where(['collection_date' => $cd, 'fund_no' => $fund, 'deposit_date' => $dd, 'mode_code' => $mode, 'is_deleted' => 0])->where('amount', (float) $amt)->exists()) {
            $res['depositsSkipped']++;

            return;
        }
        $depMap[$src] = OfficeScope::table('collection_deposits')->insertGetId([
            'collection_date' => $cd, 'office_id' => OfficeScope::ownerId(), 'fund_no' => $fund, 'deposit_date' => $dd, 'mode_code' => $mode, 'amount' => (float) $amt,
            'remarks' => self::csvUnsafe($r['remarks'] ?? '') ?: null, 'created_by' => ($r['created_by'] ?? '') ?: 'sync_import', 'created_at' => ($r['created_at'] ?? '') ?: now(),
        ]);
        $res['depositsImported']++;
    }

    private function remark(array $r, int $line, array &$res, array $funds): void
    {
        $date = $r['collection_date'] ?? '';
        $fund = $r['fund_no'] ?? '';
        $text = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', str_replace(["\r\n", "\r"], "\n", self::csvUnsafe($r['remarks'] ?? ''))) ?? '');
        if ($text === '') {
            return;
        }
        if (! mb_check_encoding($r, 'UTF-8') || mb_strlen($r['created_by'] ?? '') > 64 || (($r['created_at'] ?? '') !== '' && ! self::validTime($r['created_at']))) {
            $res['errors'][] = "Line {$line}: remark has letters that are not in UTF-8, or an invalid created_by or created_at — skipped.";

            return;
        }
        if (! self::validDate($date) || ! isset($funds[$fund])) {
            $res['errors'][] = "Line {$line}: remark has an invalid date or unknown fund — skipped.";

            return;
        }
        if (mb_strlen($text) > 1000) {
            $res['errors'][] = "Line {$line}: remark for {$date} [{$fund}] is longer than 1000 characters — skipped.";

            return;
        }
        // An existing remark is never overwritten.
        $row = OfficeScope::table('collection_remarks')->where(['collection_date' => $date, 'fund_no' => $fund])->first();
        if ($row && $row->remarks !== '') {
            $res['remarksSkipped']++;

            return;
        }
        $by = ($r['created_by'] ?? '') ?: 'sync_import';
        $row ? OfficeScope::table('collection_remarks')->where('id', $row->id)->update(['remarks' => $text, 'updated_by' => $by])
            : OfficeScope::table('collection_remarks')->insert(['collection_date' => $date, 'fund_no' => $fund, 'remarks' => $text, 'office_id' => OfficeScope::ownerId(), 'created_by' => $by, 'created_at' => ($r['created_at'] ?? '') ?: now()]);
        $res['remarksImported']++;
    }
}
