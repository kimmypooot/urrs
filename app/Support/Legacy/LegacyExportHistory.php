<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Support\OfficeScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Legacy System Export history: one row per attempt (legacy_exports), per file (legacy_export_files)
 * and per receipt in a finished package (legacy_export_items). Rows are never deleted.
 * An export belongs to the office whose receipts it holds, and only that office and those who see
 * every office may find it. One of all offices belongs to none.
 * Re-exports warn instead of blocking; the legacy append program refuses duplicates itself.
 */
final class LegacyExportHistory
{
    public const GENERATED = 'generated';

    public const DOWNLOADED = 'downloaded';

    private const DONE = ['generated', 'downloaded', 'success'];

    /**
     * The exports the signed-in person may see. Someone with no office sees none: the usual
     * narrowing would show them the exports without an office, which hold every office's receipts.
     */
    private function visible(): Builder
    {
        $q = OfficeScope::table('legacy_exports as le');

        return OfficeScope::seesAllOffices() || OfficeScope::filterId() !== null ? $q : $q->whereRaw('1 = 0');
    }

    /** @return array{id:int, code:string} */
    public function start(array $m): array
    {
        return DB::transaction(function () use ($m) {
            $id = (int) DB::table('legacy_exports')->insertGetId([
                'office_id' => OfficeScope::filterId(),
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
        $r = $this->visible()->where('le.export_code', $code)->first();

        return $r ? (array) $r : null;
    }

    public function files(int $exportId): array
    {
        return DB::table('legacy_export_files')->where('export_id', $exportId)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    }

    /** How the requested period relates to earlier completed exports. */
    public function priorExports(string $from, string $to, array $orNos): array
    {
        $done = fn () => $this->visible()->whereIn('status', self::DONE);
        $same = $done()->where('period_from', $from)->where('period_to', $to)->orderByDesc('exported_at')->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();
        $over = $done()->where('period_from', '<=', $to)->where('period_to', '>=', $from)
            ->whereRaw('NOT (period_from = ? AND period_to = ?)', [$from, $to])->orderByDesc('exported_at')->orderByDesc('id')->get()->map(fn ($r) => (array) $r)->all();
        $before = $this->alreadyExported($orNos);

        return ['first_export' => ! $same && ! $over && ! $before, 'same_period' => $same, 'overlapping' => $over, 'previously_exported' => $before];
    }

    /**
     * The receipts in $orNos that an earlier completed export included, by whoever made it: an
     * export of all offices counts too. Another office's receipt with the same number does not.
     */
    public function alreadyExported(array $orNos): array
    {
        $found = [];
        foreach (array_chunk(array_values($orNos), 1000) as $chunk) {
            $found = array_merge($found, OfficeScope::table('or_headers as h')->join('legacy_export_items as i', 'i.header_id', '=', 'h.id')
                ->join('legacy_exports as e', 'e.id', '=', 'i.export_id')
                ->whereIn('e.status', self::DONE)->whereIn('i.or_no', $chunk)->distinct()->pluck('i.or_no')->all());
        }
        sort($found);

        return array_values(array_unique($found));
    }

    public function recent(int $limit = 15): array
    {
        return $this->visible()->leftJoin('offices as o', 'o.id', '=', 'le.office_id')
            ->leftJoinSub(DB::table('legacy_export_files')->selectRaw("export_id, GROUP_CONCAT(file_name ORDER BY id SEPARATOR ', ') AS files")->groupBy('export_id'), 'f', 'f.export_id', '=', 'le.id')
            ->select('le.*', 'f.files', 'o.office_name')->orderByDesc('le.exported_at')->orderByDesc('le.id')->limit($limit)->get()->map(fn ($r) => (array) $r)->all();
    }
}
