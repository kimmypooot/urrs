<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use ZipArchive;

/**
 * Builds, verifies and archives one Legacy System Export package on disk.
 *
 * It needs no database or session, so the whole generate -> verify -> archive
 * path runs under the test suite. The controller owns permissions, export
 * history and downloads.
 *
 * Package layout, deliberately inside a folder:
 *
 *   URRS_Legacy_Export_<from>_to_<to>.zip
 *     URRS_IMPORT/ORREC.DBF
 *     URRS_IMPORT/ORDET.DBF
 *     URRS_IMPORT/APPEND.PRG
 *     URRS_IMPORT/READ-ME-FIRST.txt
 *     URRS_IMPORT/EXPECTED-TOTALS.txt
 *
 * The DBF files keep their required names. They sit in URRS_IMPORT because
 * Windows file names are not case-sensitive: ORREC.DBF extracted straight into
 * the legacy data folder would replace the live orrec.dbf and every legacy
 * receipt in it.
 */
final class LegacyExportPackager
{
    public const IMPORT_FOLDER = 'URRS_IMPORT';

    private const LOCAL_FILES = ['ORREC.DBF', 'ORDET.DBF', 'APPEND.PRG', 'READ-ME-FIRST.txt', 'EXPECTED-TOTALS.txt'];

    private string $baseDir;

    private LegacyExportService $svc;

    public function __construct(string $baseDir, ?LegacyExportService $svc = null)
    {
        $this->baseDir = rtrim($baseDir, '/\\');
        $this->svc = $svc ?? new LegacyExportService;
    }

    /** Export IDs double as file names, so only this exact shape is accepted. */
    public static function isValidCode(string $code): bool
    {
        return (bool) preg_match('/^EXP-\d{8}-\d{4,}$/', $code);
    }

    /** The download name. The files inside keep their required names. */
    public static function zipName(string $from, string $to): string
    {
        return 'URRS_Legacy_Export_'.$from.'_to_'.$to.'.zip';
    }

    /** Entries inside every package ZIP, in order. */
    public static function entries(): array
    {
        return array_map(fn (string $f): string => self::IMPORT_FOLDER.'/'.$f, self::LOCAL_FILES);
    }

    public function zipPath(string $code): string
    {
        return $this->baseDir.'/'.$code.'.zip';
    }

    /**
     * @param  array{from:string,to:string,orrec:array,ordet:array,total:float}  $export
     * @return array{zip_path:string, zip_name:string, zip_bytes:int,
     *               files:array<int,array{name:string,records:?int,bytes:int,sha256:string}>,
     *               verification:array}
     */
    public function build(string $code, array $export): array
    {
        if (! self::isValidCode($code)) {
            throw new LegacyExportPackageException("Invalid export code '{$code}'.");
        }
        if (! is_dir($this->baseDir) && ! @mkdir($this->baseDir, 0755, true) && ! is_dir($this->baseDir)) {
            throw new LegacyExportPackageException("Could not create the export storage folder {$this->baseDir}.");
        }

        $dir = $this->baseDir.'/'.$code;
        $zipPath = $this->zipPath($code);
        if (is_dir($dir) || is_file($zipPath)) {
            throw new LegacyExportPackageException("A package for {$code} already exists.");
        }
        if (! @mkdir($dir, 0755)) {
            throw new LegacyExportPackageException("Could not create the working folder for {$code}.");
        }

        $archived = false;
        try {
            $this->put("{$dir}/ORREC.DBF",
                (new DbfWriter(LegacyExportService::ORREC_FIELDS, false))->build($export['orrec']));
            $this->put("{$dir}/ORDET.DBF",
                (new DbfWriter(LegacyExportService::ORDET_FIELDS, false))->build($export['ordet']));

            // Verify what is actually on disk, not the strings still in memory.
            $verification = $this->svc->verifyPackage(
                (string) file_get_contents("{$dir}/ORREC.DBF"),
                (string) file_get_contents("{$dir}/ORDET.DBF"),
                $export['orrec'],
                $export['ordet']
            );
            if (! $verification['passed']) {
                $e = new LegacyExportPackageException('The generated DBF files failed verification.');
                $e->details = $verification['errors'];
                throw $e;
            }

            $this->put("{$dir}/APPEND.PRG", $this->svc->appendScript());
            $this->put("{$dir}/READ-ME-FIRST.txt", $this->readMe($code, $export['from'], $export['to']));
            $this->put("{$dir}/EXPECTED-TOTALS.txt", $this->expectedTotals($code, $export));

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new LegacyExportPackageException('Could not create the export archive.');
            }
            foreach (self::LOCAL_FILES as $name) {
                if (! $zip->addFile("{$dir}/{$name}", self::IMPORT_FOLDER.'/'.$name)) {
                    $zip->close();
                    throw new LegacyExportPackageException("Could not add {$name} to the export archive.");
                }
            }
            if (! $zip->close()) {
                throw new LegacyExportPackageException('The export archive could not be finalised.');
            }

            $files = [];
            foreach (self::LOCAL_FILES as $name) {
                $files[] = [
                    'name' => $name,
                    'records' => $name === 'ORREC.DBF' ? count($export['orrec'])
                               : ($name === 'ORDET.DBF' ? count($export['ordet']) : null),
                    'bytes' => (int) filesize("{$dir}/{$name}"),
                    'sha256' => (string) hash_file('sha256', "{$dir}/{$name}"),
                ];
            }
            $this->verifyArchive($zipPath, $files);
            $archived = true;

            return [
                'zip_path' => $zipPath,
                'zip_name' => self::zipName($export['from'], $export['to']),
                'zip_bytes' => (int) filesize($zipPath),
                'files' => $files,
                'verification' => $verification,
            ];
        } finally {
            // Only the verified ZIP is kept. A failure anywhere leaves nothing behind.
            if (! $archived && is_file($zipPath)) {
                @unlink($zipPath);
            }
            $this->removeDir($dir);
        }
    }

    /** Delete stored packages older than $days. Export history is never touched. */
    public function purgeOlderThan(int $days): int
    {
        // Earlier existence checks leave stale mtimes in PHP's stat cache.
        clearstatcache();
        $cutoff = time() - max(1, $days) * 86400;
        $removed = 0;
        foreach (glob($this->baseDir.'/EXP-*.zip') ?: [] as $zip) {
            if (@filemtime($zip) < $cutoff && @unlink($zip)) {
                $removed++;
            }
        }
        foreach (glob($this->baseDir.'/EXP-*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (@filemtime($dir) < $cutoff) {
                $this->removeDir($dir);
            }
        }

        return $removed;
    }

    /** Reopen the finished ZIP and prove every entry matches what was generated. */
    private function verifyArchive(string $zipPath, array $files): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new LegacyExportPackageException('The export archive could not be reopened for checking.');
        }
        try {
            if ($zip->numFiles !== count($files)) {
                throw new LegacyExportPackageException(
                    "The export archive holds {$zip->numFiles} entries; ".count($files).' were expected.');
            }
            foreach ($files as $f) {
                $data = $zip->getFromName(self::IMPORT_FOLDER.'/'.$f['name']);
                if ($data === false || hash('sha256', $data) !== $f['sha256']) {
                    throw new LegacyExportPackageException(
                        "{$f['name']} inside the export archive does not match the generated file.");
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function readMe(string $code, string $from, string $to): string
    {
        return implode("\r\n", [
            'CSC RO VIII URRS - Legacy System Export',
            'Export ID : '.$code,
            'Coverage  : '.$from.' to '.$to,
            '',
            'IMPORTANT',
            '- Never edit, rename or partly replace ORREC.DBF or ORDET.DBF.',
            '- Never copy ORREC.DBF or ORDET.DBF out of this folder into the legacy',
            '  database folder on their own. They have the same names as the legacy',
            "  system's own files and would REPLACE every receipt already there.",
            '- Back up the legacy database before importing.',
            '- Close the receipt system on every computer first.',
            '',
            '1. Back up the entire legacy database folder (normally C:\\OR\\Data). KEEP it.',
            '2. Close the receipt system on every computer that uses it.',
            '3. Copy this whole URRS_IMPORT folder into the legacy database folder.',
            '   CHECK: C:\\OR\\Data\\URRS_IMPORT\\APPEND.PRG must now exist.',
            '4. Start Visual FoxPro 9 (NOT the receipt system). In the Command window:',
            '      CD C:\\OR\\Data',
            '      DO URRS_IMPORT\\APPEND.PRG',
            '   It checks everything first. If any OR number is already in the legacy',
            '   tables, NOTHING is added and the numbers are listed in',
            '   URRS_IMPORT\\DUPLICATES.TXT.',
            '   WAIT for the message "Appended ... ORREC and ... ORDET records."',
            '   If it does not appear, STOP and do not reindex. If Visual FoxPro says',
            '   the file does not exist, the folder is not inside C:\\OR\\Data.',
            '5. Open the receipt system and choose: Reindex all Data Files.',
            '   This also PERMANENTLY removes records deleted in the legacy system;',
            '   afterwards the backup from step 1 is the only copy of them.',
            '6. Move the URRS_IMPORT folder out of the database folder so it cannot be',
            '   added a second time.',
            '7. Generate the COA report for the coverage period and compare it with',
            '   EXPECTED-TOTALS.txt.',
            '',
            'No .CDX, .IDX or .DBT files are included. They are not needed: the',
            'legacy system rebuilds its own index in step 5.',
            '',
            'If the totals do not match, restore the backup from step 1 and report',
            'the difference, quoting the Export ID above.',
        ])."\r\n";
    }

    private function expectedTotals(string $code, array $export): string
    {
        return implode("\r\n", [
            'URRS Legacy System Export - expected results',
            'Export ID : '.$code,
            'Coverage  : '.$export['from'].' to '.$export['to'],
            '',
            'ORREC.DBF   OR records        : '.count($export['orrec']),
            'ORDET.DBF   OR detail records : '.count($export['ordet']),
            'Total amount                  : '.number_format((float) $export['total'], 2),
            '',
            'After the import and reindex, the legacy COA report for this coverage',
            'period must show '.count($export['orrec']).' receipts totalling '
                .number_format((float) $export['total'], 2).'.',
        ])."\r\n";
    }

    private function put(string $path, string $contents): void
    {
        if (file_put_contents($path, $contents) === false) {
            throw new LegacyExportPackageException('Could not write '.basename($path).'.');
        }
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (glob($dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
