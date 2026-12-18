<?php

namespace App\Http\Controllers;

use App\Support\OfficeScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Which office a Regional Viewer or Administrator is looking at: one office, or all of them (blank). Kept for the session. */
class OfficeViewController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(OfficeScope::seesAllOffices(), 403);

        $officeId = $request->validate(['office_id' => ['nullable', 'integer', 'exists:offices,id,is_deleted,0']])['office_id'] ?? null;
        $officeId ? $request->session()->put('office_view', (int) $officeId) : $request->session()->forget('office_view');

        return back();
    }
}
