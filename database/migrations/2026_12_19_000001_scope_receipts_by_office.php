<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * URRS is one hub for every office, so what an office issues, deposits and
 * reports is kept apart by `office_id`. Existing rows go to the installation
 * office they were made for (the `active_office_id` setting, else the only
 * office); with neither they stay unowned and show to nobody until assigned.
 * An OR number is unique within an office, not across them.
 */
return new class extends Migration
{
    private const TABLES = [
        'or_headers', 'or_items', 'or_number_ranges', 'recycled_or_numbers', 'collection_deposits',
        'collection_remarks', 'dcar_reports', 'dcar_fund_counts', 'raaf_reports', 'ebt_entries', 'signatories',
    ];

    /** table => [old unique index, its columns after office_id is added] */
    private const UNIQUES = [
        'or_headers' => ['uq_or_no', ['or_no']],
        'recycled_or_numbers' => ['uq_recycled_or_no', ['or_no']],
        'collection_remarks' => ['uq_col_remark', ['collection_date', 'fund_no']],
        'dcar_reports' => ['uq_dcar_reports_date', ['collection_date']],
        'dcar_fund_counts' => ['uq_dcar_fund', ['collection_date', 'fund_no']],
        'raaf_reports' => ['uq_raaf_period', ['date_from', 'date_to']],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedInteger('office_id')->nullable();
                $t->foreign('office_id')->references('id')->on('offices')->cascadeOnUpdate();
            });
        }

        foreach (self::UNIQUES as $table => [$name, $columns]) {
            Schema::table($table, function (Blueprint $t) use ($name, $columns) {
                $t->dropUnique($name);
                $t->unique(['office_id', ...$columns], $name);
            });
        }

        $installation = (int) DB::table('settings')->where('setting_key', 'active_office_id')->value('setting_value');
        $owner = DB::table('offices')->where('id', $installation)->value('id')
            ?? (DB::table('offices')->where('is_deleted', 0)->count() === 1 ? DB::table('offices')->where('is_deleted', 0)->value('id') : null);

        if ($owner !== null) {
            foreach (self::TABLES as $table) {
                DB::table($table)->update(['office_id' => $owner]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::UNIQUES as $table => [$name, $columns]) {
            Schema::table($table, function (Blueprint $t) use ($name, $columns) {
                $t->dropUnique($name);
                $t->unique($columns, $name);
            });
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropForeign(['office_id']);
                $t->dropColumn('office_id');
            });
        }
    }
};
