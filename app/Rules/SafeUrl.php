<?php

namespace App\Rules;

use App\Support\SecretScrubber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Chỉ nhận HTTP/HTTPS, không kèm tài khoản hay token trong địa chỉ. */
class SafeUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = is_string($value) ? parse_url($value) : false;
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            $fail('Địa chỉ :attribute phải bắt đầu bằng http:// hoặc https://.');

            return;
        }
        if (isset($parts['user']) || SecretScrubber::scrub($value)[1] > 0) {
            $fail('Địa chỉ :attribute đang chứa tài khoản hoặc token. Hãy bỏ phần đó trước khi lưu.');
        }
    }
}
