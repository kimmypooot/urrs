<?php

namespace App\Services;

use App\Support\OfficeSettings;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Sends the ESC/P stream to the LX-300 through the Windows print queue. The
 * setting must be a shared printer path (\\server\LX300) or a printer port
 * (LPT1): a plain name would make `copy` create a FILE of that name, report
 * success, and print nothing. The system cannot see what the printer produced.
 */
final class Lx300Printer
{
    /** 'unc' (a shared printer), 'device' (LPT1, COM1, PRN) or 'invalid'. */
    public static function target(string $printer): string
    {
        $p = trim($printer);
        if ($p === '' || ! preg_match('/^[A-Za-z0-9 _.\\\\\/\-]{1,260}$/', $p)) {
            return 'invalid'; // also keeps shell metacharacters out of the setting
        }
        if (str_starts_with($p, '\\\\') || str_starts_with($p, '//')) {
            return preg_match('~^(\\\\\\\\|//)[^\\\\/]+[\\\\/][^\\\\/]+~', $p) ? 'unc' : 'invalid';
        }

        return preg_match('/^(LPT[1-9]|COM[1-9]|PRN):?$/i', $p) ? 'device' : 'invalid';
    }

    /** `copy /b` reports "1 file(s) copied" on success; "0 file(s) copied" is not one. */
    public static function copySucceeded(string $output): bool
    {
        return (bool) preg_match('/(^|\s)1 file\(s\) copied/i', $output);
    }

    /** The office's own printer, or '' when it has none. */
    public static function printerSetting(?int $office): string
    {
        return trim((string) OfficeSettings::get('lx300_printer', $office));
    }

    /** @return string|null a failure code, or null when the queue accepted the job */
    public static function send(string $bytes, string $orNo, ?int $office): ?string
    {
        $printer = self::printerSetting($office);
        if (($target = self::target($printer)) === 'invalid') {
            Log::warning('LX-300 print refused: the printer setting is not a shared printer path or a port.');

            return 'printer_setting';
        }

        $dir = storage_path('app/spool');
        is_dir($dir) || mkdir($dir, 0775, true);
        $file = $dir.DIRECTORY_SEPARATOR.'OR_'.preg_replace('/[^A-Za-z0-9_-]/', '_', $orNo).'_'.bin2hex(random_bytes(4)).'.prn';
        file_put_contents($file, $bytes);

        try {
            // A UNC share is reachable from PHP itself; the command line is the fallback (and the only way to a port).
            if ($target === 'unc' && @copy($file, $printer)) {
                return null;
            }
            $copy = new Process(['cmd', '/c', 'copy', '/b', $file, $printer]); // an array: no shell parses the names
            $copy->setTimeout(30)->run();
            if (self::copySucceeded($copy->getOutput())) {
                return null;
            }
            Log::warning('LX-300 print failed: '.trim($copy->getOutput().$copy->getErrorOutput()));

            return 'printer_unreachable';
        } finally {
            @unlink($file);
        }
    }
}
