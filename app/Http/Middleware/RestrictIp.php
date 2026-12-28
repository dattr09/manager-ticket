<?php

namespace App\Http\Middleware;

use App\Services\IpAllowList;
use Closure;
use Illuminate\Http\Request;

/** Chặn trước khi mở phiên đăng nhập, áp dụng cho cả trang của team Support lẫn link gửi dev. */
class RestrictIp
{
    public function __construct(private IpAllowList $list) {}

    public function handle(Request $request, Closure $next)
    {
        if ($this->list->allows($request)) {
            return $next($request);
        }
        $response = $request->expectsJson()
            ? response()->json(['message' => 'Website chỉ mở trong mạng nội bộ.'], 403)
            : response()->view('errors.internal', ['ip' => $request->ip()], 403);

        return $response->header('Cache-Control', 'no-store, private');
    }
}
