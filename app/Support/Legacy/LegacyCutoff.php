<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * LegacyCutoff — the last day this office's legacy OR system issued receipts
 * of its own (v2.41.0).
 *
 * One value per installation, kept in the `settings` table under
 * `legacy_cutoff_date` and set in System Settings. Until v2.40.0 it was a line
 * in config/app.php: every office installed from a package received the
 * Regional Office's date, and changing it made UPDATE.bat refuse the edited
 * program file.
 *
 * The Legacy System Export only accepts periods that start after it, because
 * the legacy system already holds its own receipts up to that day and some of
 * them were also recorded in URRS during the parallel run. Exporting into
 * that overlap would file them twice and double the COA totals.
 *
 * Not set (no row, empty, or unreadable) means "not decided yet": the export
 * refuses to run rather than guess a date. No value is assumed for an office.
 */
final class LegacyCutoff
{
    public const SETTING = 'legacy_cutoff_date';

    /**
     * May this be saved? Empty (not set) or a real calendar date that is not
     * after $today. A cutoff in the future would allow nothing to be exported
     * and cannot be the last day receipts were issued.
     */
    public static function isValid(string $value, ?string $today = null): bool
    {
        $value = trim($value);
        if ($value === '') {
            return true;
        }

        return self::parse($value) !== null && $value <= ($today ?? date('Y-m-d'));
    }

    /** The stored value as Y-m-d, or null when it is not a real date. */
    public static function parse(?string $stored): ?string
    {
        $v = trim((string) $stored);
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $v;
    }

    /** This installation's cutoff, or null when it has not been set. */
    public static function get(): ?string
    {
        try {
            return self::parse(DB::table('settings')->where('setting_key', self::SETTING)->value('setting_value'));
        } catch (Throwable $e) {
            Log::error('LegacyCutoff: the setting could not be read: '.$e->getMessage());

            return null;
        }
    }

    /** The first date an export period may start on, or null when not set. */
    public static function firstAllowed(?string $cutoff): ?string
    {
        return $cutoff === null ? null : date('Y-m-d', strtotime($cutoff.' +1 day'));
    }
}
