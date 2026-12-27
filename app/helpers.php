<?php

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\HtmlString;

if (! function_exists('vn')) {
    /** Hiển thị thời điểm UTC theo giờ Việt Nam. */
    function vn(?CarbonInterface $at, string $format = 'H:i d/m/Y', string $empty = '—'): string
    {
        return $at ? $at->copy()->setTimezone(config('ticketing.timezone'))->format($format) : $empty;
    }
}

if (! function_exists('vn_input')) {
    /** Giá trị cho ô datetime-local. */
    function vn_input(?CarbonInterface $at): string
    {
        return vn($at, 'Y-m-d\TH:i', '');
    }
}

if (! function_exists('from_vn')) {
    /** Đọc giờ Việt Nam người dùng nhập và trả về UTC. */
    function from_vn(?string $value): ?CarbonImmutable
    {
        return blank($value) ? null : CarbonImmutable::parse($value, config('ticketing.timezone'))->utc();
    }
}

if (! function_exists('hms')) {
    /** Thời lượng dễ đọc từ số giây. */
    function hms(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }
        $sign = $seconds < 0 ? '-' : '';
        $minutes = intdiv(abs($seconds), 60);

        return $sign.($minutes >= 60 ? intdiv($minutes, 60).' giờ ' : '').($minutes % 60).' phút';
    }
}

if (! function_exists('label')) {
    /** Nhãn tiếng Việt của một giá trị danh mục trong config/ticketing.php. */
    function label(string $list, ?string $key, string $empty = '—'): string
    {
        return $key === null || $key === '' ? $empty : (config("ticketing.$list.$key") ?? $key);
    }
}

if (! function_exists('asset_url')) {
    /** Tệp trong public/ kèm phiên bản, để trình duyệt giữ lại lâu mà vẫn nhận bản mới khi cập nhật. */
    function asset_url(string $path): string
    {
        return $path.'?v='.filemtime(public_path($path));
    }
}

if (! function_exists('mb_size')) {
    /** Dung lượng tính bằng MB. */
    function mb_size(int $bytes): string
    {
        return number_format($bytes / 1048576, 1, ',', '.').' MB';
    }
}

if (! function_exists('linkify')) {
    /** Escape toàn bộ nội dung rồi biến địa chỉ web thành liên kết mở thẻ mới. */
    function linkify(?string $text): HtmlString
    {
        $parts = preg_split('~(https?://[^\\s<>"\']+)~i', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            $parts[$i] = $i % 2 ? '<a href="'.e($part).'" target="_blank" rel="noopener noreferrer">'.e($part).'</a>' : e($part);
        }

        return new HtmlString(implode('', $parts));
    }
}
