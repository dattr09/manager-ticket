<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Phần của team Support. Tài khoản dev chỉ vào được trang việc của mình và phiếu của khách được giao. */
class RequireSupport
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()->is_dev) {
            abort_unless($request->routeIs('tickets.index'), 403);

            return redirect()->route('dev.home');
        }

        return $next($request);
    }
}
