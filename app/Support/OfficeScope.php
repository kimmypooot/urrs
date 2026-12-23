<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Office;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder as EloquentContract;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Whose receipts, deposits and reports a signed-in person may see: their own
 * office's. Every read of office-owned data goes through apply(), and every
 * write stamps ownerId(), so one office cannot see or change another's.
 *
 * - Someone with an office sees only that office's rows.
 * - An administrator or a regional viewer sees every office, or one when `office_id` is on the request.
 *   Their saves are narrowed to one chosen office (saveFor()), never to all they can see.
 *   What belongs to a person's own office alone (OR numbers, ranges, signatories) uses own() instead.
 * - Someone with no office sees only rows that belong to none, i.e. nothing in practice.
 * - With nobody signed in (the console, queued jobs) nothing is filtered.
 */
final class OfficeScope
{
    public static function user(): ?User
    {
        return Auth::user();
    }

    /** The signed-in person's own office, or null. */
    public static function ownerId(): ?int
    {
        $attributes = request()->attributes;

        return $attributes->has('acting_office') ? $attributes->get('acting_office') : self::user()?->office_id;
    }

    /** An administrator issuing for another office (or the test office) for the rest of this request. */
    public static function actAs(int $officeId): void
    {
        request()->attributes->set('acting_office', $officeId);
    }

    /** The one office this request saves for: from here on its reads and writes are that office's alone (see SaveToOneOffice). */
    public static function saveFor(int $officeId): void
    {
        self::actAs($officeId);
        request()->attributes->set('save_office', $officeId);
    }

    /**
     * Settles the one office this request works on, where an administrator may keep their own: the office the
     * page showed (`office_id`), else the one picked in the header, else their own. Everyone else always has
     * their own. Null when there is none, or the one sent does not exist: then nothing may be saved.
     */
    public static function settle(): ?int
    {
        if (self::seesAllOffices() && ($id = (int) (request()->input('office_id') ?: self::filterId())) > 0) {
            if (! DB::table('offices')->where('id', $id)->where('is_deleted', 0)->exists()) {
                return null;
            }
            self::saveFor($id);
        }

        return self::ownerId();
    }

    /** Why someone with no office cannot save, and what to do about it. */
    public static function missing(): string
    {
        return self::seesAllOffices()
            ? 'Choose one office at the top of the page first: this is saved for a single office. Nothing was saved.'
            : 'Your account is not placed in an office. Ask an administrator to set your unit in IMIS. Nothing was saved.';
    }

    /** The name of the office this request saves for when it is not the person's own, for the audit trail; else null. */
    public static function savingForOther(): ?string
    {
        $id = request()->attributes->get('save_office');

        return $id === null || $id === self::user()?->office_id ? null : (string) Office::where('id', $id)->value('office_name');
    }

    /** The test offices' ids: their receipts stay out of the all-offices views. */
    private static function testOfficeIds(): array
    {
        $attributes = request()->attributes;
        if (! $attributes->has('test_offices')) {
            $attributes->set('test_offices', DB::table('offices')->where('is_test', 1)->pluck('id')->all());
        }

        return $attributes->get('test_offices');
    }

    public static function seesAllOffices(): bool
    {
        return in_array(self::user()?->role, [UserRole::RegionalViewer, UserRole::Administrator], true);
    }

    /** The office a read is narrowed to: null means every office. */
    public static function filterId(): ?int
    {
        if (request()->attributes->has('save_office')) {
            return request()->attributes->get('save_office');
        }

        if (self::seesAllOffices()) {
            // An explicit ?office_id= wins; otherwise the office picked in the header (kept in the session).
            $id = (int) (request()->query('office_id') ?? (request()->hasSession() ? request()->session()->get('office_view') : 0));

            return $id > 0 ? $id : null;
        }

        return self::ownerId();
    }

    /**
     * @template T of QueryBuilder|EloquentContract
     *
     * @param  T  $query
     * @return T
     */
    public static function apply($query, string $column = 'office_id')
    {
        if (self::user() === null) {
            return $query;
        }

        $id = self::filterId();
        if (self::seesAllOffices() && $id === null) {
            $test = self::testOfficeIds();

            return $test === [] ? $query : $query->where(fn ($q) => $q->whereNull($column)->orWhereNotIn($column, $test));
        }

        return $id === null ? $query->whereNull($column) : $query->where($column, $id);
    }

    /** A query on an office-owned table, narrowed to the person's office; the table may carry an alias ("or_headers as oh"). */
    public static function table(string $table): QueryBuilder
    {
        $alias = str_contains($table, ' as ') ? explode(' as ', $table)[1] : $table;

        return self::apply(DB::table($table), "{$alias}.office_id");
    }

    /** A query on an office-owned table, strictly the signed-in person's own office whatever their role: for numbering and what they set up for their office. */
    public static function own(string $table): QueryBuilder
    {
        return self::ownApply(DB::table($table), (str_contains($table, ' as ') ? explode(' as ', $table)[1] : $table).'.office_id');
    }

    /** The same strict narrowing for a query already built. */
    public static function ownApply($query, string $column = 'office_id')
    {
        return self::user() === null ? $query : $query->where($column, self::ownerId());
    }

    /** The same narrowing as a SQL fragment for hand-written queries: [" AND col = ?", [id]], or an empty one when nothing is narrowed. */
    public static function sql(string $column): array
    {
        if (self::user() === null) {
            return ['', []];
        }

        $id = self::filterId();
        if (self::seesAllOffices() && $id === null) {
            $test = self::testOfficeIds();

            return $test === [] ? ['', []] : [" AND ({$column} IS NULL OR {$column} NOT IN (".implode(',', array_fill(0, count($test), '?')).'))', $test];
        }

        return $id === null ? [" AND {$column} IS NULL", []] : [" AND {$column} = ?", [$id]];
    }

    /** A setting that belongs to the signed-in person's office: its key with the office id on it (the plain key for someone with none). */
    public static function settingKey(string $key): string
    {
        return ($id = self::ownerId()) ? $key.'@'.$id : $key;
    }

    /** The name printed on reports and receipts for what is in scope: the office's, or "All offices". */
    public static function name(): string
    {
        $id = self::filterId();

        return $id === null ? (self::seesAllOffices() ? 'All offices' : '') : (string) Office::where('id', $id)->value('office_name');
    }

    /** The agency line of a report, with the office whose figures it shows, so two offices' reports cannot be mistaken for each other. */
    public static function agency(string $default = 'CIVIL SERVICE COMMISSION'): string
    {
        $agency = DB::table('settings')->where('setting_key', 'agency_name')->value('setting_value') ?: $default;

        return implode(' — ', array_filter([$agency, self::name()]));
    }

    /**
     * What a list of receipts calls each office, by office id, when it may mix offices ("LFO-I", or the name of one
     * with no IMIS code); null when it shows one office's receipts, which need no telling apart.
     *
     * @return array<int, string>|null
     */
    public static function labels(): ?array
    {
        if (! self::seesAllOffices() || self::filterId() !== null) {
            return null;
        }

        return Office::get(['id', 'imis_code', 'office_name'])->mapWithKeys(fn (Office $o) => [$o->id => (string) ($o->imis_code ?: $o->office_name)])->all();
    }

    /** What a report's file name says of its office: "_LFO-I", "_AllOffices", or nothing for an account with none. */
    public static function fileTag(): string
    {
        $id = self::filterId();
        if ($id === null) {
            return self::seesAllOffices() ? '_AllOffices' : '';
        }
        $office = Office::where('id', $id)->first(['imis_code', 'office_name']);
        $tag = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $office?->imis_code ?: (string) $office?->office_name), '-');

        return $tag === '' ? '' : '_'.$tag;
    }
}
