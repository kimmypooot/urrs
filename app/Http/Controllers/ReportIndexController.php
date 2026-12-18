<?php

namespace App\Http\Controllers;

use App\Support\Navigation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The Reports page: every report the person may open, each with what it is for. */
class ReportIndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $reports = Navigation::reportsFor($request->user());
        abort_if($reports === [], 403);

        return Inertia::render('Reports/Index', ['reports' => $reports]);
    }
}
