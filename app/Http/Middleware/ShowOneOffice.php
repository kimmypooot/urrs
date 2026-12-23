<?php

namespace App\Http\Middleware;

use App\Support\OfficeScope;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the reports that are one office's own accountability (the DCAR and the
 * RAAF; the region has no combined one). Someone who sees every office must
 * choose one first: the page asks which, and the PDF goes back to that page.
 */
class ShowOneOffice
{
    /** @param string $page the report's page, which its PDF returns to */
    public function handle(Request $request, Closure $next, string $page, string $title): Response
    {
        if (! OfficeScope::seesAllOffices() || OfficeScope::filterId() !== null) {
            return $next($request);
        }

        return $request->routeIs($page)
            ? Inertia::render('Reports/ChooseOffice', ['title' => $title])->toResponse($request)
            : to_route($page, $request->only(['date', 'date_from', 'date_to']));
    }
}
