<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use Illuminate\Support\Facades\DB;

/**
 * Legacy System Export history: one row per attempt (legacy_exports), per file (legacy_export_files)
 * and per receipt in a finished package (legacy_export_items). Rows are never deleted.
 * Re-exports warn instead of blocking; the legacy append program refuses duplicates itself.
 */
final class LegacyExportHistory
{
    public const GENERATED = 'generated';

    public const DOWNLOADED = 'downloaded';

    private const DONE = ['generated', 'downloaded', 'success'];

    /** @return array{id:int, code:string} */
    public function start(array $m): array
    {
        return DB::transaction(function () use ($m) {
            $id = (int) DB::table('legacy_exports')->insertGetId([
                'period_from' => $m['from'], 'period_to' => $m['to'], 'orrec_count' => $m['orrec'], 'ordet_count' => $m['ordet'],
                'total_amount' => $m['total'], 'excluded_count' => 0, 'truncated_count' => $m['truncated'],
                'status' => 'generating', 'validation' => 'pending', 'exported_by' => $m['user'], 'exported_at' => now(),
            ]);
            $code = sprintf('EXP-%s-%04d', date('Ymd'), $id);
            DB::table('legacy_exports')->where('id', $id)->update(['export_code' => $code]);

            return ['id' => $id, 'code' => $code];
        });
    }

    /** Marks an attempt complete and records its files and receipts, together. */
    public function markGenerated(int $id, array $manifest, array $members): void
    {
        DB::transaction(function () use ($id, $manifest, $members) {
            DB::table('legacy_exports')->where('id', $id)->where('status', 'generating')
                ->update(['status' => 'generated', 'validation' => 'passed', 'zip_filename' => $manifest['zip_name'], 'generated_at' => now()]);
            foreach ($manifest['files'] as $f) {
                DB::table('legacy_export_files')->insert(['export_id' => $id, 'file_name' => $f['name'], 'record_count' => $f['records'], 'byte_size' => $f['bytes'], 'sha256' => $f['sha256']]);
            }
            foreach (array_chunk($members, 500) as $chunk) {
                DB::table('legacy_export_items')->insert(array_map(fn ($m) => ['export_id' => $id, 'or_no' => $m['or_no'], 'header_id' => $m['id']], $chunk));
            }
        });
    }

    public function markFailed(int $id, string $technical, bool $validationFailed): void
    {
        DB::table('legacy_exports')->where('id', $id)->where('status', 'generating')
            ->update(['status' => 'failed', 'validation' => $validationFailed ? 'failed' : 'pending', 'error_message' => mb_substr($technical, 0, 255)]);
    }

    public function markDownloaded(int $id): void
    {
        DB::table('legacy_exports')->where('id', $id)->whereIn('status', ['generated', 'downloaded'])
            ->update(['status' => 'downloaded', 'downloaded_at' => now(), 'download_count' => DB::raw('download_count + 1')]);
    }

    public function findByCode(string $code): ?array
    {
        $r = DB::table('legacy_exports')->where('export_code', $code)->first();

        return $r ? (array) $r : null;
    }

    public function files(int $exportId): array
    {
        return DB::table('legacy_export_files')->where('export_id', $exportId)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    }

    /** How the requested period relates to earlier completed exports. */
    public function priorExports(string $from, string $to, array $orNos): array
    {
        $done = fn () => DB::table('legacy_exports')->whereIn('status', self::DONE);
        $same = $done()->where('period_from', $from)->where('period_to', $to)->orderByDesc('exported_at')->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();
        $over = $done()->where('period_from', '<=', $to)->where('period_to', '>=', $from)
            ->whereRaw('NOT (period_from = ? AND period_to = ?)', [$from, $to])->orderByDesc('exported_at')->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();
        $before = $this->alreadyExported($orNos);

        return ['first_export' => ! $same && ! $over && ! $before, 'same_period' => $same, 'overlapping' => $over, 'previously_exported' => $before];
    }

    /** The receipts in $orNos that an earlier completed export included. */
    public function alreadyExported(array $orNos): array
    {
        $found = [];
        foreach (array_chunk(array_values($orNos), 1000) as $chunk) {
            $found = array_merge($found, DB::table('legacy_export_items as i')->join('legacy_exports as e', 'e.id', '=', 'i.export_id')
                ->whereIn('e.status', self::DONE)->whereIn('i.or_no', $chunk)->distinct()->pluck('i.or_no')->all());
        }
        sort($found);

        return array_values(array_unique($found));
    }

    public function recent(int $limit = 15): array
    {
        return DB::table('legacy_exports as le')
            ->leftJoinSub(DB::table('legacy_export_files')->selectRaw("export_id, GROUP_CONCAT(file_name ORDER BY id SEPARATOR ', ') AS files")->groupBy('export_id'), 'f', 'f.export_id', '=', 'le.id')
            ->select('le.*', 'f.files')->orderByDesc('le.exported_at')->orderByDesc('le.id')->limit($limit)->get()->map(fn ($r) => (array) $r)->all();
    }
}
