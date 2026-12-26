<?php

namespace App\Support;

/** Che các đoạn nghi là mật khẩu, mã OTP, khóa hoặc token trước khi lưu. */
class SecretScrubber
{
    public const MASK = '[đã che]';

    private const PATTERNS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(-----END [A-Z ]*PRIVATE KEY-----|\z)/s' => self::MASK,
        '/\b(AKIA|ASIA)[A-Z0-9]{16}\b/' => self::MASK,
        '/\b(gh[pousr]_[A-Za-z0-9]{30,}|xox[abprs]-[A-Za-z0-9-]{10,}|sk-[A-Za-z0-9_-]{20,}|AIza[A-Za-z0-9_-]{35})/' => self::MASK,
        '/\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}/' => self::MASK,
        '/\b(Bearer|Basic)\s+[A-Za-z0-9+\/=._~-]{16,}/' => '$1 '.self::MASK,
        '#\b([a-z][a-z0-9+.-]*://[^\s:/@]+):[^\s/@]+@#i' => '$1:'.self::MASK.'@',
        // Chỉ che giá trị viết không dấu, để câu như "mật khẩu: không đăng nhập được" giữ nguyên.
        '/(?<![\p{L}\p{N}])(mật khẩu|mat khau|password|passwd|pass|pwd|mk|otp|mã otp|token|access[_ -]?token|api[_ -]?key|client[_ -]?secret|secret)(\s*(?:là|is)?\s*[:=]\s*)(?!\[đã che\])[\x21-\x7E]{4,}(?=\s|$)/iu' => '$1$2'.self::MASK,
        '/(?<=[?&])(token|access_token|key|api_key|sig|signature|password|pass|auth)=[^&\s#]{6,}/i' => '$1='.self::MASK,
    ];

    /** @return array{0: string, 1: int} Nội dung đã che và số đoạn bị che. */
    public static function scrub(string $text): array
    {
        $total = 0;
        foreach (self::PATTERNS as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text, -1, $count) ?? $text;
            $total += $count;
        }

        return [$text, $total];
    }

    /** @return array{0: array, 1: int} */
    public static function scrubArray(array $data): array
    {
        $total = 0;
        array_walk_recursive($data, function (&$value) use (&$total) {
            if (is_string($value) && $value !== '') {
                [$value, $count] = self::scrub($value);
                $total += $count;
            }
        });

        return [$data, $total];
    }
}
