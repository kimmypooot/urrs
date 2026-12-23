<?php

namespace App\Http\Middleware;

use App\Support\OfficeScope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Settles which one office a save belongs to, before anything is read or
 * written. Someone who sees every office saves for the office the page showed
 * (`office_id`), else the one picked in the header; with all offices shown the
 * save is refused. Everyone else always saves for their own.
 */
class SaveToOneOffice
{
    public function handle(Request $request, Closure $next): Response
    {
        // Before any office is set up there is none to choose.
        if (! OfficeScope::seesAllOffices() || ! DB::table('offices')->where('is_deleted', 0)->exists()) {
            return $next($request);
        }

        $office = (int) ($request->has('office_id') ? $request->input('office_id') : OfficeScope::filterId());

        if (! DB::table('offices')->where('id', $office)->where('is_deleted', 0)->exists()) {
            $message = 'Choose one office at the top of the page first: this is saved for a single office. Nothing was saved.';

            return back()->withErrors(['office_id' => $message])->with('error', $message);
        }

        OfficeScope::saveFor($office);

        return $next($request);
    }
}
