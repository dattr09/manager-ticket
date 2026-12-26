<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Mỗi yêu cầu: tài khoản còn hoạt động, đã đổi mật khẩu tạm và đã bật xác thực hai lớp nếu vai trò bắt buộc. */
class EnsureAccountReady
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->json(['message' => 'Tài khoản đã bị khóa.'], 401) : redirect()->route('login')->with('error', 'Tài khoản đã bị khóa.');
        }
        if ($user->must_change_password && ! $request->routeIs('account.*', 'logout')) {
            return redirect()->route('account.show')->with('error', 'Hãy đổi mật khẩu tạm trước khi tiếp tục.');
        }
        if ($user->needsMfa() && ! $user->mfa_confirmed_at && ! $request->routeIs('account.*', 'logout')) {
            return redirect()->route('account.show')->with('error', 'Vai trò của bạn cần bật xác thực hai lớp trước khi tiếp tục.');
        }

        return $next($request);
    }
}
