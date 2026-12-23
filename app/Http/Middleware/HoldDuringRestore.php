<?php

namespace App\Http\Middleware;

use App\Services\Backup\RestoreGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 503 while the database is being restored, before anything reads it. After a restore that was
 * cut off, only what an administrator needs to restore again still opens.
 */
class HoldDuringRestore
{
    private const STILL_OPEN = ['backup', 'backup/*', 'login', 'logout', 'sso', 'sso/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $state = RestoreGate::enter();
        if ($state === null || ($state === RestoreGate::UNFINISHED && $request->is(...self::STILL_OPEN))) {
            return $next($request);
        }

        $message = $state === RestoreGate::RESTORING
            ? 'The URRS database is being restored. Nothing you just sent was saved. Keep this page open and try again in a few minutes.'
            : 'The last restore of the URRS database did not finish, so URRS is closed to protect the records. Nothing you just sent was saved. An administrator must restore the database again.';

        return ($request->expectsJson() && ! $request->hasHeader('X-Inertia')
            ? response()->json(['message' => $message], 503)
            : response()->view('restoring', ['message' => $message], 503))->withHeaders(['Retry-After' => '60', 'Cache-Control' => 'no-store']);
    }

    /** The answer has been sent: this request is no longer in the way of a restore. */
    public function terminate(): void
    {
        RestoreGate::leave();
    }
}
