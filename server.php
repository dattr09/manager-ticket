<?php

// Bộ định tuyến cho `php artisan serve` (máy cá nhân và bản dùng thử), máy chủ thật không dùng tệp này.
// Máy chủ có sẵn của PHP không cho trình duyệt giữ lại CSS, JS nên trang nào cũng phải tải lại từ đầu:
// chuyển trang chậm, và chỉ cần hụt một lượt tải là trang mất giao diện.
$public = getcwd();
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

if (preg_match('~^/(assets/[\w.-]+\.(css|js)|favicon\.(svg))$~', $uri, $m) && is_file($public.$uri)) {
    $body = file_get_contents($public.$uri);
    header('Content-Type: '.['css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'svg' => 'image/svg+xml'][$m[3] ?? $m[2]]);
    header('X-Content-Type-Options: nosniff');
    // Địa chỉ có ?v= đổi theo nội dung tệp nên giữ lâu được.
    header('Cache-Control: '.(isset($_GET['v']) ? 'public, max-age=31536000, immutable' : 'no-cache'));
    header('Vary: Accept-Encoding');
    if (str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip')) {
        $body = gzencode($body, 6);
        header('Content-Encoding: gzip');
    }
    header('Content-Length: '.strlen($body));
    echo $body;

    return true;
}

if ($uri !== '/' && file_exists($public.$uri)) {
    return false;
}

require_once $public.'/index.php';
