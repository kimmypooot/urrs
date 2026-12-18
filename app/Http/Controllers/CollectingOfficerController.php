<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AuditEntry;
use App\Models\Office;
use App\Models\User;
use App\Services\ImisOfficers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Collecting officers: who holds a URRS role and in which office, kept in step
 * with IMIS both ways. IMIS decides who may sign in; this page reads it, and
 * sends a role change or an office move back to IMIS (which records it, and
 * refuses what the signed-in person may not do there). A person's office and
 * role then follow them here at their next sign-in, or at once on Sync.
 */
class CollectingOfficerController extends Controller
{
    public function index(ImisOfficers $imis): Response
    {
        $error = null;
        $officers = $offices = [];

        try {
            ['data' => $officers, 'offices' => $offices] = $imis->users();
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        $offices = ImisOfficers::cashierOffices($offices);

        $local = User::whereIn('imis_user_id', array_column($officers, 'id'))->get()->keyBy('imis_user_id');
        $known = Office::where('is_deleted', 0)->pluck('imis_code')->filter()->all();

        return Inertia::render('Officers/Index', [
            'officers' => array_map(fn (array $o) => $o + [
                'last_login_at' => $local->get($o['id'])?->last_login_at?->toDateTimeString(),
                // An administrator (the developer or the focal person) is not tied to an office, so there is nothing to be missing.
                'office_known' => $o['role_code'] === UserRole::Administrator->value || in_array($o['office_code'], $known, true),
            ], $officers),
            'offices' => $offices,
            'roles' => array_map(fn (UserRole $r) => ['value' => $r->value, 'label' => $r->label()], UserRole::cases()),
            'error' => $error,
            'connected' => $imis->configured(),
        ]);
    }

    /** Staff to give a role to: IMIS's active people matching the search. */
    public function staff(Request $request, ImisOfficers $imis): JsonResponse
    {
        $search = trim((string) $request->query('search'));
        if (mb_strlen($search) < 2) {
            return response()->json(['data' => []]);
        }

        try {
            return response()->json(['data' => $imis->staff($search)]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    /** Brings IMIS's offices and each officer's office and role into URRS now, without waiting for their sign-in. */
    public function sync(Request $request, ImisOfficers $imis): RedirectResponse
    {
        try {
            ['data' => $officers, 'offices' => $offices] = $imis->users();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $offices = ImisOfficers::cashierOffices($offices);
        $by = $request->user()->username;
        $added = DB::transaction(function () use ($offices, $officers, $by) {
            $added = 0;
            foreach ($offices as $o) {
                $existing = Office::where('imis_code', $o['code'])->where('is_deleted', 0)->first()
                    ?? Office::whereRaw('LOWER(TRIM(office_name)) = ?', [mb_strtolower(trim($o['name']))])->where('is_deleted', 0)->whereNull('imis_code')->first();
                if ($existing) {
                    // IMIS names the office; keep ours the same unless another live office already has that name.
                    $taken = Office::where('is_deleted', 0)->whereKeyNot($existing->id)->whereRaw('LOWER(TRIM(office_name)) = ?', [mb_strtolower(trim($o['name']))])->exists();
                    $existing->forceFill(['imis_code' => $o['code']] + ($taken ? [] : ['office_name' => $o['name']]))->save();

                    continue;
                }
                DB::table('offices')->insert(['office_name' => $o['name'], 'imis_code' => $o['code'], 'office_address' => 'N/A', 'contact_details' => 'N/A', 'created_by' => $by]);
                $added++;
            }

            foreach ($officers as $o) {
                $user = User::where('imis_user_id', $o['id'])->first();
                $role = UserRole::tryFrom((string) $o['role_code']);
                if ($user && $role) {
                    $user->forceFill(['role' => $role, 'position' => $o['position'] ?: $user->position, 'office_id' => Office::where('imis_code', $o['office_code'])->value('id')])->save();
                }
            }

            return $added;
        });
        AuditEntry::record('config_change', 'offices', 'imis-sync', null, ['offices_added' => $added, 'officers' => count($officers)], $by);

        return back()->with('status', "Synced with IMIS: {$added} new office".($added === 1 ? '' : 's').', '.count($officers).' collecting officer'.(count($officers) === 1 ? '' : 's').'.');
    }

    public function role(Request $request, int $imisUser, ImisOfficers $imis): RedirectResponse
    {
        $data = $request->validate(['role_code' => ['nullable', Rule::enum(UserRole::class)]]);

        try {
            $person = $imis->setRole($imisUser, (int) $request->user()->imis_user_id, $data['role_code'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditEntry::record('config_change', 'users', (string) $imisUser, null, ['imis_user' => $imisUser, 'role' => $data['role_code'] ?? null], $request->user()->username);

        return back()->with('status', ($data['role_code'] ?? null) ? "{$person['name']} is now a ".UserRole::from($data['role_code'])->label().'.' : "{$person['name']} no longer holds a URRS role.");
    }

    public function reassign(Request $request, int $imisUser, ImisOfficers $imis): RedirectResponse
    {
        $move = $request->validate([
            'to_unit_id' => ['required', 'integer'],
            'effective_date' => ['required', 'date'],
            'order_number' => ['nullable', 'string', 'max:100'],
            'order_date' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], ['to_unit_id.required' => 'Choose the office to move them to.', 'effective_date.required' => 'Enter the date the move takes effect.']);

        try {
            $person = $imis->reassign($imisUser, (int) $request->user()->imis_user_id, $move);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditEntry::record('config_change', 'users', (string) $imisUser, null, ['imis_user' => $imisUser, 'reassigned_to' => $move['to_unit_id'], 'effective' => $move['effective_date']], $request->user()->username);

        return back()->with('status', "{$person['name']}'s reassignment is recorded in IMIS. Their office here follows once it takes effect, at their next sign-in or on Sync.");
    }
}
