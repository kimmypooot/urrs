<?php

namespace App\Services\Reports;

use App\Support\OfficeScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The prepared-by and approved-by names reports print. The office's defaults (from settings) unless the person
 * generating the report picked another prepared-by in ?prepared_by= (only names on the office's signatory list count).
 * Approved by is always the head of the office.
 */
final class Signatories
{
    /** @return array{prepared:array{name:string,designation:string},approved:array{name:string,designation:string}} */
    public static function forReports(): array
    {
        $settings = DB::table('settings')->whereIn('setting_key', [self::settingKey('signatory_prepared_by'), self::settingKey('signatory_approved_by')])->pluck('setting_value', 'setting_key');
        $designations = self::listed()->mapWithKeys(fn ($d, $n) => [trim($n) => $d]);

        $one = function (string $key, string $param) use ($settings, $designations) {
            $picked = trim((string) request()->query($param));
            $name = $designations->has($picked) ? $picked : trim((string) ($settings[$key] ?? ''));

            return ['name' => $name, 'designation' => (string) ($designations[$name] ?? '')];
        };

        // Approved by is always the head of the office (IMIS names them); the saved default only covers an office with none.
        $head = OfficeScope::table('signatories')->where('is_active', 1)->where('is_head', 1)->first(['signat_name', 'designation']);
        $approved = $head
            ? ['name' => trim($head->signat_name), 'designation' => (string) $head->designation]
            : $one(self::settingKey('signatory_approved_by'), '');

        return ['prepared' => $one(self::settingKey('signatory_prepared_by'), 'prepared_by'), 'approved' => $approved];
    }

    /** For the pickers on the report pages: everyone offered, and who is chosen now.
     *
     * @return array{options: list<array{value:string,label:string}>, selected: array{prepared_by:string}, approved: array{name:string, designation:string}}
     */
    public static function forPickers(): array
    {
        $now = self::forReports();

        return [
            'options' => self::listed()->map(fn ($d, $n) => ['value' => trim($n), 'label' => trim($n).($d ? " — {$d}" : '')])->values()->all(),
            'selected' => ['prepared_by' => $now['prepared']['name']],
            'approved' => ['name' => $now['approved']['name'], 'designation' => $now['approved']['designation']],
        ];
    }

    /** The setting of the office whose report it is; with all offices shown, of the person's own. */
    private static function settingKey(string $key): string
    {
        return ($id = OfficeScope::filterId()) ? $key.'@'.$id : OfficeScope::settingKey($key);
    }

    /** @return Collection<string, string> designation by name */
    private static function listed()
    {
        return OfficeScope::table('signatories')->where('is_active', 1)->orderBy('signat_name')->pluck('designation', 'signat_name');
    }
}
