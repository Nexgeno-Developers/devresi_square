<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While PRELAUNCH_MODE is on, public sign-in and sign-up send visitors to the Coming soon page. */
class ClosedUntilLaunch
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('prelaunch.enabled')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'ResiSquare is not open yet. Book a demo to see it first.'], 403);
        }

        return redirect()->route('coming-soon');
    }
}
