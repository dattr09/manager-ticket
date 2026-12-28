<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;

/** Mã 6 số dùng chung cho mọi link phiếu. Đổi mã thì mọi máy đang mở bằng mã cũ phải nhập lại. */
class DevAccess
{
    private const SESSION = 'dev_access';

    private const SESSION_AT = 'dev_access_at';

    // Nhập mã một lần dùng được trong một ngày làm việc, tính từ lúc nhập, không gia hạn khi đang dùng.
    private const HOURS = 8;

    private const WINDOW = 900;

    // Cả văn phòng thường chung một IP, nên giới hạn chặt theo trình duyệt và nới hơn theo IP.
    private const PER_BROWSER = 5;

    private const PER_IP = 30;

    public function code(): string
    {
        $stored = Setting::read('dev_code');
        if ($stored === null) {
            return $this->change();
        }

        return Crypt::decryptString($stored);
    }

    public function change(?string $code = null): string
    {
        $code ??= str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Setting::put('dev_code', Crypt::encryptString($code));

        return $code;
    }

    /** Support đang đăng nhập xem được luôn, dev phải nhập đúng mã hiện tại. */
    public function allows(Request $request): bool
    {
        if ($request->user()?->is_active) {
            return true;
        }

        return (int) $request->session()->get(self::SESSION_AT) > now()->subHours(self::HOURS)->timestamp
            && hash_equals($this->fingerprint(), (string) $request->session()->get(self::SESSION));
    }

    /** @return string|null Lỗi để hiển thị, null là đã mở. */
    public function unlock(Request $request, string $code): ?string
    {
        $keys = ['dev-code-browser:'.$request->session()->getId() => self::PER_BROWSER, 'dev-code-ip:'.$request->ip() => self::PER_IP];
        foreach ($keys as $key => $max) {
            // Đếm trước rồi mới so mã, để nhiều lượt gửi cùng lúc không vượt được giới hạn.
            if (RateLimiter::hit($key, self::WINDOW) > $max) {
                return 'Nhập sai quá nhiều lần. Hãy thử lại sau '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' phút hoặc hỏi lại Support.';
            }
        }
        if (! hash_equals($this->code(), $code)) {
            Audit::log('dev_code_failed');

            return 'Mã không đúng. Hãy hỏi Support mã hiện tại.';
        }
        foreach (array_keys($keys) as $key) {
            RateLimiter::decrement($key, self::WINDOW);
        }
        $request->session()->regenerate();
        $request->session()->put([self::SESSION => $this->fingerprint(), self::SESSION_AT => now()->timestamp]);

        return null;
    }

    private function fingerprint(): string
    {
        return hash_hmac('sha256', 'dev:'.$this->code(), (string) config('app.key'));
    }
}
