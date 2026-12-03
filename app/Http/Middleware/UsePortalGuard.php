<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class UsePortalGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $portal = $request->header('X-Portal-Role', $request->query('portal'));

        if (! in_array($portal, ['administrator', 'staff'], true)) {
            return response()->json(['message' => 'A valid staff portal is required.'], 400);
        }

        Auth::shouldUse($portal);

        if (! Auth::guard($portal)->check()) {
            return response()->json(['message' => 'Your session has expired. Sign in again to continue.'], 401);
        }

        return $next($request);
    }
}
