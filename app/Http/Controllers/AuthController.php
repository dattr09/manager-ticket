<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $email = strtolower($data['email']);
        $keys = ["login:$email|{$request->ip()}" => 5, "login:$email" => 20, "login-ip:{$request->ip()}" => 50];
        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['email' => 'Thử đăng nhập quá nhiều lần. Vui lòng chờ '.ceil(RateLimiter::availableIn($key) / 60).' phút.'])->status(429);
            }
        }
        $user = User::where('email', $email)->first();
        // Luôn băm một lần để thời gian trả lời không lộ tài khoản có tồn tại hay không.
        $valid = Hash::check($data['password'], $user?->password ?? '$2y$12$'.str_repeat('a', 53)) && $user?->is_active;
        if (! $valid) {
            foreach ($keys as $key => $max) {
                RateLimiter::hit($key, 900);
            }
            Audit::log('login_failed', $user, ['email' => $email]);
            throw ValidationException::withMessages(['email' => 'Email hoặc mật khẩu không đúng.']);
        }
        RateLimiter::clear("login:$email|{$request->ip()}");
        if ($user->usesMfa() && $user->mfa_confirmed_at) {
            $request->session()->regenerate();
            $request->session()->put('mfa', ['user_id' => $user->id, 'at' => now()->timestamp]);

            return redirect()->route('login.mfa');
        }

        return $this->enter($request, $user);
    }

    public function showMfa(Request $request)
    {
        return $this->pending($request) ? view('auth.mfa') : redirect()->route('login');
    }

    public function mfa(Request $request, Mfa $mfa)
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login')->with('error', 'Phiên xác thực đã hết hạn. Hãy đăng nhập lại.');
        }
        $data = $request->validate(['code' => ['required', 'string', 'max:30']]);
        if (RateLimiter::tooManyAttempts("mfa:{$user->id}", 5)) {
            throw ValidationException::withMessages(['code' => 'Nhập sai quá nhiều lần. Hãy thử lại sau 15 phút.'])->status(429);
        }
        if (! $mfa->verify($user, $data['code'])) {
            RateLimiter::hit("mfa:{$user->id}", 900);
            Audit::log('mfa_failed', $user, [], $user->id);
            throw ValidationException::withMessages(['code' => 'Mã xác thực không đúng.']);
        }
        RateLimiter::clear("mfa:{$user->id}");
        $request->session()->forget('mfa');

        return $this->enter($request, $user);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showForgot()
    {
        return view('auth.forgot');
    }

    public function forgot(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        if (User::active()->where('email', strtolower($request->input('email')))->exists()) {
            // Gửi sau khi đã trả lời, để thời gian phản hồi không lộ email nào có tài khoản.
            $email = strtolower($request->input('email'));
            defer(fn () => rescue(fn () => Password::sendResetLink(['email' => $email])));
        }

        return back()->with('success', 'Nếu email có trong hệ thống, bạn sẽ nhận được liên kết đặt mật khẩu trong vài phút.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['token' => ['required'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()]]);
        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'must_change_password' => false])->save();
            $user->revokeSessions();
            Audit::log('password_reset', $user, [], $user->id);
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->with('error', 'Liên kết không đúng, đã dùng hoặc đã hết hạn. Hãy yêu cầu liên kết mới.');
        }

        return redirect()->route('login')->with('success', 'Đã đặt mật khẩu. Hãy đăng nhập.');
    }

    private function pending(Request $request): ?User
    {
        $pending = $request->session()->get('mfa');

        return $pending && now()->timestamp - $pending['at'] < 600 ? User::active()->find($pending['user_id']) : null;
    }

    private function enter(Request $request, User $user)
    {
        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        Audit::log('login', $user);

        return redirect()->intended(route('tickets.index'));
    }
}
