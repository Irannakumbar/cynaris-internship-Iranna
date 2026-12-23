<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts route access strictly to authenticated users with the admin role.
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(401, 'Authentication required.');
        }

        if ($user->role !== 'admin') {
            abort(403, 'Forbidden. Administrator access required.');
        }

        return $next($request);
    }
}
