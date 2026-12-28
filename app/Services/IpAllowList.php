<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\IpUtils;

/** Danh sách địa chỉ IP được mở website. Để trống thì ai cũng mở được. */
class IpAllowList
{
    public const KEY = 'allowed_ips';

    /** @return list<string> */
    public function ranges(): array
    {
        return self::parse(Setting::read(self::KEY));
    }

    public function allows(Request $request): bool
    {
        // Lối thoát khi lỡ khóa hết: đặt TICKET_IP_CHECK=false trong .env.
        if (! config('ticketing.ip_check')) {
            return true;
        }
        $ranges = $this->ranges();

        return ! $ranges || IpUtils::checkIp((string) $request->ip(), $ranges);
    }

    /** Kiểm tra từng dòng, và không cho lưu danh sách khiến chính người lưu bị khóa. */
    public function save(Request $request, ?string $text): void
    {
        $ranges = self::parse($text);
        foreach ($ranges as $range) {
            if (! self::valid($range)) {
                throw ValidationException::withMessages([self::KEY => "“{$range}” không phải địa chỉ IP hoặc dải IP hợp lệ."]);
            }
        }
        if ($ranges && self::hiddenByProxy($request)) {
            throw ValidationException::withMessages([self::KEY => 'Website đang chạy sau Cloudflare hoặc proxy nên chưa thấy IP thật của người mở. Hãy cấu hình máy chủ nhận IP thật trước khi giới hạn.']);
        }
        if ($ranges && ! IpUtils::checkIp((string) $request->ip(), $ranges)) {
            throw ValidationException::withMessages([self::KEY => "Danh sách chưa có IP bạn đang dùng ({$request->ip()}). Lưu như vậy thì chính bạn sẽ không vào lại được."]);
        }
        Setting::put(self::KEY, $ranges ? trim((string) $text) : null);
    }

    /** Có proxy chuyển tiếp mà máy chủ chưa được cấu hình để tin: mọi người sẽ mang chung IP của proxy. */
    public static function hiddenByProxy(Request $request): bool
    {
        $real = $request->header('CF-Connecting-IP') ?: trim(explode(',', (string) $request->header('X-Forwarded-For'))[0]);

        return $real !== '' && $real !== $request->ip();
    }

    /** Gợi ý để thêm: IPv6 của một máy đổi thường xuyên, phần đầu /64 mới là của mạng. */
    public static function suggest(string $ip): string
    {
        return str_contains($ip, ':') ? inet_ntop(substr(inet_pton($ip), 0, 8).str_repeat("\0", 8)).'/64' : $ip;
    }

    /**
     * Mỗi dòng một địa chỉ, phần sau dấu # là ghi chú.
     *
     * @return list<string>
     */
    private static function parse(?string $text): array
    {
        $text = preg_replace('/#.*$/m', '', (string) $text);

        return preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
    }

    private static function valid(string $range): bool
    {
        [$ip, $bits] = explode('/', $range, 2) + [1 => null];
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        // Dải quá rộng gần như mở cho cả internet, thường là gõ nhầm.
        [$min, $max] = str_contains($ip, ':') ? [32, 128] : [8, 32];

        return $bits === null || (ctype_digit($bits) && $bits >= $min && $bits <= $max);
    }
}
