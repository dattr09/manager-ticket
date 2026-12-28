<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\Mfa;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function show(Request $request, Mfa $mfa)
    {
        $user = $request->user();

        return view('auth.account', ['user' => $user, 'qr' => $user->mfa_secret && ! $user->mfa_confirmed_at ? $mfa->qrCode($user) : null]);
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => ['required', 'current_password'], 'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()]]);
        $first = $request->user()->must_change_password;
        $request->user()->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        $request->user()->revokeSessions($request->session()->getId());
        Audit::log('password_changed', $request->user());

        // Lần đầu đăng nhập: đổi xong thì mở tiếp link đang định xem.
        return $first ? redirect()->intended(route('tickets.index'))->with('success', 'Đã đổi mật khẩu.') : back()->with('success', 'Đã đổi mật khẩu và đăng xuất các phiên khác.');
    }

    public function logoutOthers(Request $request)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $request->user()->revokeSessions($request->session()->getId());
        Audit::log('sessions_revoked', $request->user());

        return back()->with('success', 'Đã đăng xuất các phiên khác.');
    }

    public function startMfa(Request $request, Mfa $mfa)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        abort_unless($request->user()->usesMfa(), 404);
        abort_if($request->user()->mfa_confirmed_at !== null, 409);
        $mfa->start($request->user());

        return back();
    }

    public function confirmMfa(Request $request, Mfa $mfa)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        abort_unless($request->user()->usesMfa(), 404);
        abort_if($request->user()->mfa_confirmed_at !== null, 409);
        $codes = $mfa->confirm($request->user(), $data['code']);
        if (! $codes) {
            return back()->with('error', 'Mã không đúng. Hãy kiểm tra giờ trên điện thoại rồi thử lại.');
        }
        Audit::log('mfa_enabled', $request->user());

        return back()->with('success', 'Đã bật xác thực hai lớp.')->with('recovery_codes', $codes);
    }

    public function disableMfa(Request $request, Mfa $mfa)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $mfa->disable($request->user());
        Audit::log('mfa_disabled', $request->user());

        return back()->with('success', 'Đã tắt xác thực hai lớp.');
    }
}
