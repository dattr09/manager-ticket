<?php

// Tệp chạy website trên hosting. Mã nguồn nằm ở thư mục ticket-app, bên ngoài thư mục web,
// để không ai tải được .env hay tệp đính kèm bằng đường dẫn. Thư mục đó được tìm ngược lên từ đây.
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$root = null;
for ($dir = __DIR__, $i = 0; $i < 4 && ! $root; $i++) {
    $dir = dirname($dir);
    $root = @is_file($dir.'/ticket-app/bootstrap/app.php') ? $dir.'/ticket-app' : null;
}
if (! $root) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Không tìm thấy thư mục ticket-app. Thư mục này phải nằm cạnh thư mục web (public_html), không nằm bên trong.');
}

if (! is_file($root.'/.env')) {
    header('Cache-Control: no-store');
    // Trang cài đặt gọi địa chỉ này để biết hosting đã đọc tệp .htaccess hay chưa.
    if (strpos($_SERVER['REQUEST_URI'], '/kiem-tra-duong-dan') === 0) {
        exit('ticket-ok');
    }
    header('Location: /caidat.php', true, 302);
    exit;
}

if (file_exists($maintenance = $root.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $root.'/vendor/autoload.php';

$app = require_once $root.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
