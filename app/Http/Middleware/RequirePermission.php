<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        foreach ($permissions as $permission) {
            if ($request->user()->allows($permission)) {
                return $next($request);
            }
        }
        abort(403);
    }
}
