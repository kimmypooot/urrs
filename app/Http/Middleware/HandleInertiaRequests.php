<?php

namespace App\Http\Middleware;

use App\Services\Reports\Signatories;
use App\Support\Navigation;
use App\Support\OfficeScope;
use App\Support\Security\SessionLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    ...$user->only('id', 'name', 'username', 'email', 'photo_url'),
                    // Shown without the parenthetical title: "Personnel Specialist I (Human Resource Specialist I)" reads "Personnel Specialist I".
                    'position' => $user->position === null ? null : trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $user->position)),
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                ] : null,
                // For hiding controls only (useAuthorization); every route
                // checks its policy regardless. Add entries as modules arrive.
                'permissions' => $user ? array_map(fn ($p) => $p->value, $user->role->permissions()) : [],
            ],
            // Drives the idle/absolute timeout warning.
            'sessionLimits' => fn () => $user ? app(SessionLimits::class)->forClient($request->session()) : null,
            'app' => ['version' => config('urrs.version')],
            'navigation' => $user ? Navigation::for($user) : [],
            // The header's office picker, for the roles that see every office.
            'officeView' => fn () => $user && OfficeScope::seesAllOffices() ? [
                'current' => OfficeScope::filterId(),
                'offices' => DB::table('offices')->where('is_deleted', 0)->orderBy('office_name')->get(['id', 'office_name'])
                    ->map(fn ($o) => ['value' => $o->id, 'label' => $o->office_name])->all(),
            ] : null,
            // Who prepared and approved the report being generated: only the report pages need it.
            'reportSigners' => fn () => $user && $request->isMethod('GET') && ($request->is('reports/*') || $request->is('deposits'))
                ? Signatories::forPickers() : null,
            'imisUrl' => config('services.imis.portal_url'),
            'flash' => [
                'error' => fn () => $request->session()->get('error'),
                // Identifies the message: the kit toasts each id once (a partial reload keeps the old flash).
                'id' => fn () => $request->session()->has('status') || $request->session()->has('error') ? Str::uuid()->toString() : null,
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
