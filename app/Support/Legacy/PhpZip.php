<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use ZipArchive;

/**
 * PhpZip: whether PHP's zip extension is turned on (v2.42.1).
 *
 * Legacy Data Import opens the uploaded ZIP and Legacy System Export makes
 * one, both with ZipArchive, which exists only when the zip extension is
 * loaded. XAMPP ships it turned off (";extension=zip" in php.ini), so a new
 * office computer can lack it. Checking first gives the administrator a
 * message that names the fix instead of PHP's "Class not found".
 */
final class PhpZip
{
    public const MISSING = 'PHP\'s zip extension is turned off on this computer, so URRS cannot open or make ZIP files. '
        .'Ask the system administrator to turn on extension=zip in C:\xampp\php\php.ini and then stop and start Apache '
        .'(Installation Guide, Part B).';

    public static function available(): bool
    {
        // false: ZipArchive is built into PHP, never a file for the autoloader.
        return class_exists('ZipArchive', false);
    }
}
