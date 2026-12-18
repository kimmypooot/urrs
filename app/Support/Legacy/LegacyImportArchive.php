<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use RuntimeException;
use ZipArchive;

/**
 * LegacyImportArchive — the uploaded ZIP of a legacy data folder (v2.41.0).
 *
 * Nothing in an upload is trusted. The archive is refused as a whole when any
 * entry name is unsafe (a ".." segment, an absolute path or drive letter, a
 * backslash or control character), when it holds a symbolic link, too many
 * entries, or more uncompressed data than allowed. Only the files of the one
 * folder the administrator chooses are extracted, under fixed names chosen
 * here (never names taken from the archive), into the batch folder under
 * storage/, which the web server refuses to serve. Each extracted file is
 * size-capped while it is written, so a ZIP bomb stops at the cap.
 *
 * A folder qualifies when it holds orrec.dbf and ordet.dbf. orrec.zip beside
 * them (the legacy system's own archive of older receipt headers) is used
 * when present. A folder that also holds APPEND.PRG or EXPECTED-TOTALS.txt is
 * a URRS export package (URRS receipts sent to the legacy system) and cannot
 * be chosen: importing it would bring URRS's own receipts back.
 */
final class LegacyImportArchive
{
    private const DEFAULTS = [
        'max_upload_mb' => 150,      // also limited by PHP upload_max_filesize / post_max_size
        'max_entries' => 10000,
        'max_total_mb' => 2048,     // all entries, uncompressed, as declared
        'max_file_mb' => 512,      // each extracted file
        'max_ratio' => 250,      // uncompressed / compressed, for files over 10 MB
        'retention_days' => 30,       // uploaded and extracted files, after a batch ends
        'step_seconds' => 900,      // Import: the most one group of receipts may take; restarted for every group
        'backup_max_hours' => 24,       // a verified backup no older than this is required
    ];

    public static function limits(): array
    {
        $cfg = $GLOBALS['cfg']['legacy_import'] ?? [];

        return array_merge(self::DEFAULTS, is_array($cfg) ? array_intersect_key($cfg, self::DEFAULTS) : []);
    }

    /** PHP's own ceiling on an upload, in bytes. */
    public static function phpUploadLimit(): int
    {
        $b = function (string $v): int {
            $v = trim($v);
            $n = (int) $v;
            $u = strtolower(substr($v, -1));

            return $u === 'g' ? $n << 30 : ($u === 'm' ? $n << 20 : ($u === 'k' ? $n << 10 : $n));
        };
        $up = $b((string) ini_get('upload_max_filesize'));
        $post = $b((string) ini_get('post_max_size'));

        return min(array_filter([$up, $post]) ?: [0]);
    }

    /** The largest upload accepted, in bytes. */
    public static function maxUpload(): int
    {
        $own = self::limits()['max_upload_mb'] << 20;
        $php = self::phpUploadLimit();

        return $php > 0 ? min($own, $php) : $own;
    }

    /** Check one $_FILES entry; null when it may be stored. */
    public static function checkUpload(?array $f): ?string
    {
        if (! PhpZip::available()) {
            return PhpZip::MISSING;
        }
        if (! $f || ! isset($f['error'])) {
            return 'Choose the ZIP file of the legacy data folder.';
        }
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            return 'The file is larger than this server accepts ('.self::mb(self::maxUpload()).'). Ask the system administrator to raise the PHP upload limits.';
        }
        if ($f['error'] === UPLOAD_ERR_NO_FILE) {
            return 'Choose the ZIP file of the legacy data folder.';
        }
        if ($f['error'] !== UPLOAD_ERR_OK || (! is_uploaded_file((string) $f['tmp_name']) && ! app()->runningUnitTests())) {
            return 'The file did not arrive completely. Try again.';
        }
        if ((int) $f['size'] > self::maxUpload()) {
            return 'The file is larger than '.self::mb(self::maxUpload()).'.';
        }
        if (strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'zip') {
            return 'Upload a .zip file.';
        }
        $sig = (string) @file_get_contents((string) $f['tmp_name'], false, null, 0, 4);
        if ($sig !== "PK\x03\x04") {
            return 'The file is not a ZIP archive.';
        }

        return null;
    }

    public static function mb(int $bytes): string
    {
        return number_format($bytes / 1048576, 0).' MB';
    }

    /**
     * Read the archive's table of contents and find the folders that can be
     * imported. Throws RuntimeException with a message for the user when the
     * archive is refused.
     *
     * @return array{entries:int, total:int, folders:array<string,array>}
     */
    public static function inspect(string $zipPath): array
    {
        $lim = self::limits();
        if (! PhpZip::available()) {
            throw new RuntimeException(PhpZip::MISSING);
        }
        $z = new ZipArchive;
        if ($z->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The ZIP archive could not be opened. It may be damaged.');
        }
        try {
            if ($z->numFiles > $lim['max_entries']) {
                throw new RuntimeException("The archive holds {$z->numFiles} entries; at most {$lim['max_entries']} are accepted.");
            }
            $total = 0;
            $byDir = [];
            for ($i = 0; $i < $z->numFiles; $i++) {
                $s = $z->statIndex($i);
                $name = (string) $s['name'];
                if (! self::safeName($name)) {
                    throw new RuntimeException('The archive contains an unsafe file name, so it was refused as a whole.');
                }
                if ($z->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) {
                    throw new RuntimeException('The archive contains a symbolic link, so it was refused as a whole.');
                }
                $total += (int) $s['size'];
                if (str_ends_with($name, '/')) {
                    continue;
                }
                $dir = trim(dirname($name), '.');
                $byDir[$dir === '' ? '.' : $dir][strtolower(basename($name))] = $i;
            }
            if ($total > $lim['max_total_mb'] << 20) {
                throw new RuntimeException('The archive would expand to more than '.$lim['max_total_mb'].' MB.');
            }
            $folders = [];
            foreach ($byDir as $dir => $files) {
                if (! isset($files['orrec.dbf'], $files['ordet.dbf'])) {
                    continue;
                }
                $info = ['orrec' => $files['orrec.dbf'], 'ordet' => $files['ordet.dbf'], 'orrec_zip' => $files['orrec.zip'] ?? null,
                    'urrs_export' => isset($files['append.prg']) || isset($files['expected-totals.txt'])];
                foreach (['orrec' => 'orrec_records', 'ordet' => 'ordet_records'] as $k => $out) {
                    $hdr = self::head($z, $files[$k === 'orrec' ? 'orrec.dbf' : 'ordet.dbf']);
                    $info[$out] = $hdr['records'];
                    $info[$k.'_updated'] = $hdr['updated'];
                }
                $folders[$dir] = $info;
            }
            ksort($folders);

            return ['entries' => $z->numFiles, 'total' => $total, 'folders' => $folders];
        } finally {
            $z->close();
        }
    }

    /**
     * Extract the chosen folder's tables into $dir under fixed names.
     *
     * @return array<string,array{file:string, sha256:string, size:int, entry:string}>
     */
    public static function extract(string $zipPath, string $folder, string $dir): array
    {
        $found = self::inspect($zipPath)['folders'][$folder] ?? null;
        if ($found === null) {
            throw new RuntimeException('That folder does not hold orrec.dbf and ordet.dbf.');
        }
        if ($found['urrs_export']) {
            throw new RuntimeException('That folder is a URRS export package (URRS receipts sent to the legacy system). It cannot be imported.');
        }
        $z = new ZipArchive;
        if ($z->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The ZIP archive could not be opened.');
        }
        $out = [];
        try {
            $out['current'] = self::copyEntry($z, $found['orrec'], "$dir/orrec_current.dbf");
            $out['details'] = self::copyEntry($z, $found['ordet'], "$dir/ordet.dbf");
            if ($found['orrec_zip'] !== null) {
                $inner = self::copyEntry($z, $found['orrec_zip'], "$dir/orrec_archive.zip");
                $iz = new ZipArchive;
                if ($iz->open("$dir/orrec_archive.zip", ZipArchive::RDONLY) !== true) {
                    throw new RuntimeException('orrec.zip in that folder could not be opened.');
                }
                try {
                    $hit = [];
                    for ($i = 0; $i < $iz->numFiles; $i++) {
                        $n = (string) $iz->statIndex($i)['name'];
                        if (! self::safeName($n)) {
                            throw new RuntimeException('orrec.zip contains an unsafe file name.');
                        }
                        if (strtolower(basename($n)) === 'orrec.dbf') {
                            $hit[] = $i;
                        }
                    }
                    if (count($hit) !== 1) {
                        throw new RuntimeException('orrec.zip must hold exactly one orrec.dbf.');
                    }
                    $out['archive'] = self::copyEntry($iz, $hit[0], "$dir/orrec_archive.dbf");
                    $out['archive']['entry'] = $inner['entry'].' > '.$out['archive']['entry'];
                } finally {
                    $iz->close();
                    @unlink("$dir/orrec_archive.zip");
                }
            }
        } finally {
            $z->close();
        }

        return $out;
    }

    /** Is a name inside the archive safe to handle? */
    public static function safeName(string $n): bool
    {
        if ($n === '' || strlen($n) > 255 || preg_match('/[\x00-\x1F\\\\]/', $n) || $n[0] === '/' || preg_match('/^[A-Za-z]:/', $n)) {
            return false;
        }
        foreach (explode('/', $n) as $seg) {
            if ($seg === '..') {
                return false;
            }
        }

        return true;
    }

    /** Record count and last update of a DBF inside the archive, from its first 32 bytes. */
    private static function head(ZipArchive $z, int $i): array
    {
        $s = $z->getStreamIndex($i);
        $h = $s ? (string) fread($s, 32) : '';
        if ($s) {
            fclose($s);
        }
        if (strlen($h) < 32) {
            return ['records' => null, 'updated' => null];
        }

        return ['records' => unpack('V', substr($h, 4, 4))[1], 'updated' => sprintf('20%02d-%02d-%02d', ord($h[1]) % 100, ord($h[2]), ord($h[3]))];
    }

    private static function copyEntry(ZipArchive $z, int $i, string $to): array
    {
        $lim = self::limits();
        $st = $z->statIndex($i);
        $max = $lim['max_file_mb'] << 20;
        if ((int) $st['size'] > $max) {
            throw new RuntimeException(basename((string) $st['name']).' is larger than '.$lim['max_file_mb'].' MB.');
        }
        if ((int) $st['size'] > 10 << 20 && (int) $st['size'] > $lim['max_ratio'] * max(1, (int) $st['comp_size'])) {
            throw new RuntimeException(basename((string) $st['name']).' expands far more than ordinary data does, so it was refused.');
        }
        $in = $z->getStreamIndex($i);
        $outF = @fopen($to, 'xb');
        if (! $in || ! $outF) {
            throw new RuntimeException('A file could not be extracted.');
        }
        $ctx = hash_init('sha256');
        $n = 0;
        while (! feof($in)) {
            $buf = (string) fread($in, 1 << 20);
            $n += strlen($buf);
            if ($n > max($max, (int) $st['size'])) {
                fclose($in);
                fclose($outF);
                @unlink($to);
                throw new RuntimeException('A file grew past its declared size while being extracted, so it was refused.');
            }
            hash_update($ctx, $buf);
            fwrite($outF, $buf);
        }
        fclose($in);
        fclose($outF);

        return ['file' => basename($to), 'sha256' => hash_final($ctx), 'size' => $n, 'entry' => (string) $st['name']];
    }
}
