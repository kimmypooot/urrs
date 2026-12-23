<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The settings each office has for itself, kept as "key@office". Before, one
 * value served every office. That value still counts until an office saves its
 * own, except for a printer or a cutoff date: those were set for the office
 * URRS was first installed for, and in any other they would print receipts in
 * the wrong office or let the wrong period be exported.
 */
final class OfficeSettings
{
    public const DEFAULTS = [
        'low_or_number_alert' => '10',
        'low_or_alert_frequency' => '1',
        'lx300_printer' => '',
        'or_print_confirm' => '1',
        'legacy_cutoff_date' => '',
    ];

    private const FIRST_OFFICE_ONLY = ['lx300_printer', 'legacy_cutoff_date'];

    public static function key(string $key, int $office): string
    {
        return $key.'@'.$office;
    }

    /** The office's value, or null when none is stored for it. */
    public static function get(string $key, ?int $office): ?string
    {
        $stored = DB::table('settings')->whereIn('setting_key', $office === null ? [$key] : [self::key($key, $office), $key])->pluck('setting_value', 'setting_key');

        if ($office !== null && $stored->has(self::key($key, $office))) {
            return (string) $stored[self::key($key, $office)];
        }
        if (! $stored->has($key) || (in_array($key, self::FIRST_OFFICE_ONLY, true) && ($office === null || $office !== self::firstOffice()))) {
            return null;
        }

        return (string) $stored[$key];
    }

    /** @return array<string, string> every setting of the office, with the default where none is stored */
    public static function all(int $office): array
    {
        return collect(self::DEFAULTS)->map(fn (string $default, string $key) => self::get($key, $office) ?? $default)->all();
    }

    /** The office URRS was installed for, or the only one there is. */
    private static function firstOffice(): ?int
    {
        $id = (int) DB::table('settings')->where('setting_key', 'active_office_id')->value('setting_value');
        if ($id > 0) {
            return $id;
        }
        $offices = DB::table('offices')->where('is_deleted', 0)->limit(2)->pluck('id');

        return $offices->count() === 1 ? (int) $offices[0] : null;
    }
}
