<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** `has_access:a,b` — any one permission of the active role is enough (med-expo). */
class HasAccess
{
    public function handle(Request $request, Closure $next, string ...$access)
    {
        abort_unless($request->user()?->hasAccess(...$access), 403);

        return $next($request);
    }
}
