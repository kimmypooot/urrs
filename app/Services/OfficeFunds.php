<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Fund;
use App\Models\User;
use App\Support\OfficeScope;
use Illuminate\Support\Facades\DB;

/**
 * Which funds a person may use for receipts, decided by their office. The one
 * place that decides it, so the form, issuing and editing cannot disagree.
 *
 * The office comes from the signed-in account (IMIS unit -> offices.imis_code),
 * never from the request. Someone with no office cannot issue once offices exist. An office whose funds were never configured may
 * use every fund; once configured, only its active funds, and none means
 * nothing can be issued. Receipts already issued are never checked against
 * this: it governs new ones, and changing the fund of one.
 */
final class OfficeFunds
{
    /**
     * @return array{office: ?array{id:int,name:string}, restricted: bool, funds: list<array{fund_no:string,fund_desc:string}>, default: ?string, blocked: ?string}
     */
    public static function forUser(User $user): array
    {
        $all = Fund::orderBy('fund_no')->get(['fund_no', 'fund_desc'])->map->only(['fund_no', 'fund_desc'])->all();
        $out = ['office' => null, 'restricted' => false, 'funds' => $all, 'default' => null, 'blocked' => null];

        // An administrator is not held to an office: every fund, whether or not they have one. Their own
        // office's default fund is still preselected, so the account codes load without a click.
        if ($user->role === UserRole::Administrator) {
            $acting = OfficeScope::ownerId();
            $own = $acting === null ? null : self::office((int) $acting);
            $out['default'] = $own?->funds_configured ? DB::table('office_funds')->where('office_id', $own->id)->where('is_default', 1)->value('fund_no') : null;

            return $out;
        }

        $office = null;
        if ($user->office_id !== null) {
            $office = self::office((int) $user->office_id);
            if ($office === null) {
                return ['restricted' => true, 'funds' => [], 'blocked' => 'Your user account is assigned to an office that no longer exists. Ask an administrator to check your office in IMIS.'] + $out;
            }
        } elseif (DB::table('offices')->where('is_deleted', 0)->exists()) {
            return ['restricted' => true, 'funds' => [], 'blocked' => 'Your account is not placed in an office. Ask an administrator to set your unit in IMIS.'] + $out;
        }

        if ($office === null) {
            return $out;
        }

        $out['office'] = ['id' => (int) $office->id, 'name' => $office->office_name];

        if ($office->status !== 'active') {
            return ['restricted' => true, 'funds' => [], 'blocked' => "Your office, {$office->office_name}, is inactive, so it cannot issue new Official Receipts. Ask an administrator to reactivate it, or to assign you to another office."] + $out;
        }
        if (! $office->funds_configured) {
            return $out;
        }

        $rows = DB::table('office_funds')->where('office_id', $office->id)->get(['fund_no', 'is_default']);
        $active = $rows->pluck('fund_no')->map(fn ($f) => (string) $f)->all();
        $default = (string) ($rows->firstWhere('is_default', 1)->fund_no ?? '');

        $out['restricted'] = true;
        $out['funds'] = array_values(array_filter($all, fn ($f) => in_array((string) $f['fund_no'], $active, true)));
        $out['default'] = in_array($default, $active, true) ? $default : null;
        if (! $out['funds']) {
            $out['blocked'] = "No funds are active for new Official Receipts in {$office->office_name}. Ask an administrator to select its active funds.";
        }

        return $out;
    }

    public static function allows(array $ctx, string $fundNo): bool
    {
        return $ctx['blocked'] === null && in_array($fundNo, array_map(fn ($f) => (string) $f['fund_no'], $ctx['funds']), true);
    }

    /** A message when this fund may not be used for a new receipt, else null. */
    public static function refusal(array $ctx, string $fundNo): ?string
    {
        if ($ctx['blocked'] !== null) {
            return $ctx['blocked'];
        }
        if (self::allows($ctx, $fundNo)) {
            return null;
        }

        $where = $ctx['office'] ? " in {$ctx['office']['name']}" : '';
        $list = implode(', ', array_map(fn ($f) => (string) $f['fund_no'], $ctx['funds']));

        return "Fund {$fundNo} is not active for new Official Receipts{$where}. ".($list !== '' ? "Choose one of its active funds: {$list}." : 'Choose an active fund.');
    }

    /** The default-fund value meaning "no default: personnel pick the fund themselves". */
    public const NO_DEFAULT = '-';

    /**
     * Checks an office's fund settings from the form. $mode is 'all' (never restricted) or
     * 'selected' (only $funds, with $default one of them or NO_DEFAULT).
     *
     * @param  list<string>  $known  every fund number that exists
     * @return array{configured: bool, funds: list<string>, default: ?string, errors: array<string,string>}
     */
    public static function validateConfig(string $mode, array $funds, ?string $default, array $known): array
    {
        $errors = [];
        $known = array_map('strval', $known);
        $clean = [];
        foreach ($funds as $f) {
            $f = trim((string) $f);
            if ($f === '' || in_array($f, $clean, true)) {
                continue;
            }
            if (! in_array($f, $known, true)) {
                $errors['funds'] = "Fund {$f} does not exist. Choose funds from the list.";

                continue;
            }
            $clean[] = $f;
        }
        $default = $default === null ? null : trim($default);

        if ($mode === 'all') {
            if ($clean || ($default !== null && $default !== '' && $default !== self::NO_DEFAULT)) {
                $errors['fund_mode'] = 'Active funds and a default fund apply only to "Only the funds selected below". Choose that option to limit this office\'s funds.';
            }

            return ['configured' => false, 'funds' => [], 'default' => null, 'errors' => $errors];
        }
        if ($mode !== 'selected') {
            $errors['fund_mode'] = 'Choose which funds this office may use for new Official Receipts.';

            return ['configured' => false, 'funds' => [], 'default' => null, 'errors' => $errors];
        }

        $resolved = null;
        if ($default === null || $default === '') {
            if ($clean) {
                $errors['default_fund'] = 'Choose a default fund, or choose "No default" if personnel should select a fund themselves.';
            }
        } elseif ($default !== self::NO_DEFAULT) {
            if (! in_array($default, $clean, true)) {
                $errors['default_fund'] = 'The default fund must be one of the active funds selected for this office.';
            } else {
                $resolved = $default;
            }
        }

        return ['configured' => true, 'funds' => array_values(array_filter($known, fn ($k) => in_array($k, $clean, true))), 'default' => $resolved, 'errors' => $errors];
    }

    /** The funds an office may use, as it was saved: whether configured, its funds, its default. */
    public static function configOf(int $officeId): array
    {
        $configured = (bool) DB::table('offices')->where('id', $officeId)->value('funds_configured');
        $rows = DB::table('office_funds')->where('office_id', $officeId)->orderBy('fund_no')->get(['fund_no', 'is_default']);

        return [
            'configured' => $configured,
            'funds' => $rows->pluck('fund_no')->map(fn ($f) => (string) $f)->all(),
            'default' => ($d = $rows->firstWhere('is_default', 1)) ? (string) $d->fund_no : null,
        ];
    }

    /** Saves a validated config (see validateConfig) for the office. */
    public static function save(int $officeId, array $valid, string $by): void
    {
        DB::table('offices')->where('id', $officeId)->update(['funds_configured' => $valid['configured'] ? 1 : 0]);
        DB::table('office_funds')->where('office_id', $officeId)->update(['is_default' => 0]);
        $keep = $valid['configured'] ? $valid['funds'] : [];
        DB::table('office_funds')->where('office_id', $officeId)->whereNotIn('fund_no', $keep)->delete();
        foreach ($keep as $f) {
            DB::table('office_funds')->upsert([['office_id' => $officeId, 'fund_no' => $f, 'is_default' => $f === $valid['default'] ? 1 : 0, 'created_by' => $by]], ['office_id', 'fund_no'], ['is_default']);
        }
    }

    private static function office(int $id): ?object
    {
        return DB::table('offices')->where('id', $id)->where('is_deleted', 0)->first(['id', 'office_name', 'status', 'funds_configured']);
    }
}
