<?php

namespace App\Services\Reports;

use App\Support\OfficeScope;
use Illuminate\Support\Facades\DB;

/** The prepared-by and approved-by names reports print, from settings, with designations from the signatories list. */
final class Signatories
{
    /** @return array{prepared:array{name:string,designation:string},approved:array{name:string,designation:string}} */
    public static function forReports(): array
    {
        $settings = DB::table('settings')->whereIn('setting_key', [OfficeScope::settingKey('signatory_prepared_by'), OfficeScope::settingKey('signatory_approved_by')])->pluck('setting_value', 'setting_key');
        $designations = OfficeScope::table('signatories')->pluck('designation', 'signat_name')->mapWithKeys(fn ($d, $n) => [trim($n) => $d]);

        $one = fn (string $key) => ['name' => ($name = trim((string) ($settings[$key] ?? ''))), 'designation' => (string) ($designations[$name] ?? '')];

        return ['prepared' => $one(OfficeScope::settingKey('signatory_prepared_by')), 'approved' => $one(OfficeScope::settingKey('signatory_approved_by'))];
    }
}
