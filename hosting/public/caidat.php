<?php

// Trang cài đặt qua trình duyệt, dành cho hosting không có SSH. Chỉ có trong gói zip.
// Phải nhập đúng mã trong ticket-app/MA-CAI-DAT.txt. Cài xong trang này và tệp mã tự xóa.
// Viết theo cú pháp PHP cũ để hosting chọn sai phiên bản vẫn đọc được thông báo.

error_reporting(E_ALL);
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex');

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function input($key, $default = '')
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : $default;
}

/** Ghi giá trị vào .env sao cho mật khẩu có ký tự đặc biệt vẫn được đọc lại đúng. */
function env_value($value)
{
    return '"'.strtr((string) $value, array('\\' => '\\\\', '"' => '\\"', '$' => '\\$')).'"';
}

function find_app()
{
    for ($dir = __DIR__, $i = 0; $i < 4; $i++) {
        $dir = dirname($dir);
        if (@is_file($dir.'/ticket-app/bootstrap/app.php')) {
            return $dir.'/ticket-app';
        }
    }

    return null;
}

function page($title, $body)
{
    echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        .'<title>'.h($title).'</title><link rel="stylesheet" href="/assets/bootstrap.min.css"></head>'
        .'<body class="bg-light"><main class="container py-4 py-md-5" style="max-width: 720px"><h1 class="h3 mb-4">'.h($title).'</h1>'.$body.'</main></body></html>';
    exit;
}

function alert($tone, $html)
{
    return '<div class="alert alert-'.$tone.'">'.$html.'</div>';
}

function field($name, $label, $type = 'text', $default = '', $hint = '', $required = true)
{
    // Không in lại mật khẩu ra trang.
    $value = $type === 'password' ? '' : input($name, $default);

    return '<div class="mb-3"><label class="form-label" for="'.$name.'">'.h($label).'</label><input class="form-control" id="'.$name.'" name="'.$name.'" type="'.$type.'" value="'.h($value).'"'
        .($required ? ' required' : '').' autocomplete="'.($type === 'password' ? 'new-password' : 'off').'">'.($hint ? '<div class="form-text">'.h($hint).'</div>' : '').'</div>';
}

/** Câu lệnh cron với đúng đường dẫn PHP của hosting này. */
function cron_command($root)
{
    $php = PHP_BINDIR.'/php';
    // open_basedir có thể không cho kiểm tra tệp này, khi đó vẫn dùng đường dẫn do PHP báo.
    if (! ini_get('open_basedir') && ! @is_executable($php)) {
        $php = 'php';
    }

    return $php.' '.$root.'/artisan schedule:run >/dev/null 2>&1';
}

/** Khởi động ứng dụng trong ticket-app để chạy lệnh. */
function boot_app($root)
{
    @set_time_limit(300);
    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
}

function artisan($command, array $options)
{
    if (Illuminate\Support\Facades\Artisan::call($command, $options) !== 0) {
        throw new RuntimeException(trim(Illuminate\Support\Facades\Artisan::output()));
    }
}

function finish($root)
{
    @unlink($root.'/MA-CAI-DAT.txt');

    return @unlink(__FILE__);
}

$root = find_app();
if (! $root) {
    page('Chưa tìm thấy mã nguồn', alert('danger', 'Không thấy thư mục <strong>ticket-app</strong>. Thư mục này phải nằm <strong>cạnh</strong> thư mục web (thường là public_html), không nằm bên trong.'));
}

$codeFile = $root.'/MA-CAI-DAT.txt';
$code = is_file($codeFile) ? trim((string) file_get_contents($codeFile)) : '';
$installed = is_file($root.'/.env');
if ($code === '') {
    http_response_code($installed ? 404 : 403);
    page($installed ? 'Website đã được cài' : 'Thiếu mã cài đặt', $installed
        ? alert('success', 'Không cần cài lại. <a href="/">Mở website</a>')
        : alert('danger', 'Không đọc được tệp <strong>ticket-app/MA-CAI-DAT.txt</strong>. Hãy giải nén lại gói zip.'));
}

// Kiểm tra máy chủ.
$problems = array();
if (PHP_VERSION_ID < 80300) {
    $problems[] = 'Website đang chạy PHP '.h(PHP_VERSION).'. Cần đổi sang <strong>PHP 8.3 trở lên</strong> trong phần quản lý hosting.';
}
$missing = array_filter(array('pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'ctype', 'dom', 'xml', 'xmlwriter', 'tokenizer', 'session', 'curl', 'filter', 'iconv'), function ($ext) {
    return ! extension_loaded($ext);
});
if ($missing) {
    $problems[] = 'PHP thiếu phần mở rộng: <strong>'.h(implode(', ', $missing)).'</strong>. Hãy bật trong phần quản lý hosting hoặc nhờ nhà cung cấp.';
}
foreach (array('', '/storage/app/private', '/storage/logs', '/storage/framework/views', '/storage/framework/cache/data', '/bootstrap/cache') as $dir) {
    if (! is_writable($root.$dir)) {
        $problems[] = 'Không ghi được vào thư mục <strong>'.h('ticket-app'.$dir).'</strong>. Hãy bấm Fix Permissions trong File Manager, hoặc nhờ nhà cung cấp hosting đặt lại quyền.';
    }
}
if (str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])) !== '/') {
    $problems[] = 'Website phải nằm ở gốc của một tên miền hoặc tên miền phụ, ví dụ ticket.congty.vn, không chạy được trong thư mục con.';
}
$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$https = (! empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
$local = (bool) preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host);
if (! $https && ! $local) {
    $problems[] = 'Bạn đang mở bằng http. Website lưu mật khẩu của khách nên bắt buộc có SSL. Hãy cấp SSL cho tên miền rồi mở lại bằng <strong>https://</strong>.';
}
if (! preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)) {
    $problems[] = 'Tên miền không hợp lệ.';
}
if ($problems) {
    page('Hosting chưa sẵn sàng', alert('warning', 'Xử lý các mục dưới đây rồi tải lại trang này.').'<ul class="list-group"><li class="list-group-item">'.implode('</li><li class="list-group-item">', $problems).'</li></ul>');
}

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$errors = array();
if ($post && ! hash_equals($code, trim(input('code')))) {
    sleep(1);
    $errors[] = 'Mã cài đặt không đúng. Mở tệp ticket-app/MA-CAI-DAT.txt để xem mã.';
}

$codeField = field('code', 'Mã cài đặt', 'text', '', 'Nằm trong tệp ticket-app/MA-CAI-DAT.txt, mở bằng File Manager để xem.');

// Đã cài rồi mà vừa giải nén gói mới: chỉ cập nhật cấu trúc dữ liệu, giữ nguyên dữ liệu.
if ($installed) {
    if ($post && ! $errors) {
        try {
            boot_app($root);
            artisan('migrate', array('--force' => true));
            artisan('view:clear', array());
            // Bỏ bản mã cũ PHP còn giữ trong bộ nhớ, để không chạy lẫn mã cũ và mã mới.
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            page('Đã cập nhật xong', (finish($root) ? '' : alert('warning', 'Hãy xóa tệp <strong>caidat.php</strong> trong thư mục web.'))
                .alert('success', 'Dữ liệu cũ được giữ nguyên. <a href="/">Mở website</a>'));
        } catch (Throwable $e) {
            $errors[] = 'Chưa cập nhật được: '.$e->getMessage();
        }
    }
    page('Cập nhật website', ($errors ? alert('danger', implode('<br>', array_map('h', $errors))) : '')
        .alert('info', 'Website đã được cài. Bước này cập nhật lên phiên bản vừa giải nén và giữ nguyên dữ liệu. Nên sao lưu trước.')
        .'<form method="post">'.$codeField.'<button class="btn btn-primary">Cập nhật</button></form>');
}

if ($post && ! $errors) {
    $v = array();
    foreach (array('db_host', 'db_name', 'db_user', 'name', 'email', 'mail_host', 'mail_port', 'mail_user', 'mail_from') as $key) {
        $v[$key] = trim(input($key));
    }
    $v['db_pass'] = input('db_pass');
    $v['mail_pass'] = input('mail_pass');
    $password = input('password');

    foreach ($_POST as $value) {
        if (! is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value) || ! mb_check_encoding($value, 'UTF-8')) {
            $errors[] = 'Có ô chứa ký tự không hợp lệ, ví dụ dấu xuống dòng.';
            break;
        }
    }
    if ($v['db_name'] === '' || $v['db_user'] === '' || $v['name'] === '') {
        $errors[] = 'Hãy nhập đủ tên cơ sở dữ liệu, tài khoản cơ sở dữ liệu và họ tên.';
    }
    if (! preg_match('/^[a-z0-9._-]+$/i', $v['db_host']) || ! preg_match('/^[\w$-]*$/', $v['db_name'])) {
        $errors[] = 'Máy chủ hoặc tên cơ sở dữ liệu có ký tự không hợp lệ.';
    }
    if (! filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email đăng nhập không đúng.';
    }
    if (mb_strlen($password) < 10 || ! preg_match('/[A-Za-z]/', $password) || ! preg_match('/\d/', $password)) {
        $errors[] = 'Mật khẩu đăng nhập cần ít nhất 10 ký tự, có chữ và số.';
    } elseif (strlen($password) > 72) {
        $errors[] = 'Mật khẩu đăng nhập quá dài.';
    } elseif ($password !== input('password2')) {
        $errors[] = 'Hai lần nhập mật khẩu chưa giống nhau.';
    }
    if ($v['mail_host'] !== '' && (! filter_var($v['mail_from'], FILTER_VALIDATE_EMAIL) || ! ctype_digit($v['mail_port']))) {
        $errors[] = 'Đã nhập máy chủ gửi thư thì cần nhập đúng cổng và địa chỉ người gửi.';
    }

    if (! $errors) {
        try {
            $db = new PDO('mysql:host='.$v['db_host'].';dbname='.$v['db_name'].';charset=utf8mb4', $v['db_user'], $v['db_pass'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10));
            $version = (string) $db->query('SELECT VERSION()')->fetchColumn();
            // MariaDB có thể tự báo kèm tiền tố 5.5.5-.
            if (version_compare(preg_replace('/^5\.5\.5-/', '', $version), stripos($version, 'mariadb') !== false ? '10.6' : '8.0', '<')) {
                $errors[] = "Cơ sở dữ liệu là $version. Cần MariaDB 10.6 trở lên hoặc MySQL 8.0 trở lên.";
            }
            // Lần cài trước dừng giữa chừng để lại bảng nhưng chưa có tài khoản nào thì được cài tiếp.
            $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            $resumable = in_array('migrations', $tables, true) && in_array('dev_groups', $tables, true) && ! $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($tables && ! $resumable) {
                $errors[] = 'Cơ sở dữ liệu này đã có dữ liệu, có thể đang dùng cho website khác. Hãy tạo một cơ sở dữ liệu mới, để trống.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Không kết nối được cơ sở dữ liệu. Kiểm tra lại tên, tài khoản và mật khẩu. Chi tiết: '.$e->getMessage();
        }
    }

    if (! $errors) {
        $smtp = $v['mail_host'] !== '';
        $env = array(
            'APP_NAME' => 'Cánh Cam Ticket', 'APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_DEBUG' => 'false',
            'APP_URL' => ($https ? 'https://' : 'http://').$host, 'APP_LOCALE' => 'vi', 'APP_FALLBACK_LOCALE' => 'vi', 'BCRYPT_ROUNDS' => '12',
            'LOG_CHANNEL' => 'daily', 'LOG_LEVEL' => 'info',
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => $v['db_host'], 'DB_PORT' => '3306', 'DB_DATABASE' => $v['db_name'], 'DB_USERNAME' => $v['db_user'], 'DB_PASSWORD' => $v['db_pass'],
            'SESSION_DRIVER' => 'database', 'SESSION_LIFETIME' => '480', 'SESSION_ENCRYPT' => 'true', 'SESSION_SECURE_COOKIE' => $https ? 'true' : 'false', 'SESSION_SAME_SITE' => 'lax',
            'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'database', 'FILESYSTEM_DISK' => 'local',
            'MAIL_MAILER' => $smtp ? 'smtp' : 'log', 'MAIL_HOST' => $v['mail_host'], 'MAIL_PORT' => $smtp ? $v['mail_port'] : '587', 'MAIL_USERNAME' => $v['mail_user'], 'MAIL_PASSWORD' => $v['mail_pass'],
            'MAIL_FROM_ADDRESS' => $smtp ? $v['mail_from'] : $v['email'], 'MAIL_FROM_NAME' => 'Team Support Cánh Cam',
            'TICKET_OUTBOUND_PAUSED' => 'false', 'TICKET_IP_CHECK' => 'true', 'TICKET_MFA_REQUIRED' => 'false',
        );
        $text = "# Giữ kín tệp này. Mất APP_KEY thì không đọc lại được mật khẩu khách đã lưu.\n";
        foreach ($env as $key => $value) {
            $text .= $key.'='.env_value($value)."\n";
        }
        // Chế độ x: hai người bấm cài cùng lúc thì chỉ một người đi tiếp.
        $file = @fopen($root.'/.env', 'x');
        if (! $file) {
            $errors[] = 'Không tạo được tệp ticket-app/.env. Hãy tải lại trang.';
        } else {
            @chmod($root.'/.env', 0600);
            fwrite($file, $text);
            fclose($file);
            try {
                boot_app($root);
                artisan('migrate', array('--force' => true));
                artisan('db:seed', array('--class' => 'Database\Seeders\SetupSeeder', '--force' => true));
                $user = App\Models\User::create(array('name' => $v['name'], 'email' => strtolower($v['email']), 'password' => $password, 'is_admin' => true, 'must_change_password' => false));
                App\Services\Audit::log('admin_created_cli', $user, array(), $user->id);
            } catch (Throwable $e) {
                // Bỏ .env để sửa thông tin rồi cài lại được ngay.
                @unlink($root.'/.env');
                $errors[] = 'Chưa cài được. Thử lại, nếu vẫn lỗi hãy gửi thông báo này để được hỗ trợ: '.$e->getMessage();
            }
            if (! $errors) {
                page('Đã cài xong', (finish($root) ? '' : alert('warning', 'Hãy xóa tệp <strong>caidat.php</strong> trong thư mục web.'))
                    .alert('success', 'Đăng nhập bằng <strong>'.h(strtolower($v['email'])).'</strong> và mật khẩu bạn vừa đặt.')
                    .'<p>Còn một bước: tạo Cron Job chạy <strong>mỗi phút</strong> (năm ô thời gian đều là dấu *) với câu lệnh dưới đây. Hãy chép lại trước khi rời trang này.</p>'
                    .'<textarea class="form-control font-monospace mb-3" rows="3" readonly onclick="this.select()">'.h(cron_command($root)).'</textarea>'
                    .'<a class="btn btn-primary" href="/">Mở website</a>');
            }
        }
    }
}

page('Cài đặt Cánh Cam Ticket', ($errors ? alert('danger', implode('<br>', array_map('h', $errors))) : '')
    .'<div id="rewrite" hidden>'.alert('warning', 'Hosting chưa đọc tệp <strong>.htaccess</strong> nên các trang bên trong sẽ báo 404. Trên CyberPanel: mở trang quản lý website, vào <strong>Rewrite Rules</strong> bấm Save, hoặc khởi động lại LiteSpeed, rồi tải lại trang này.').'</div>'
    .'<form method="post" class="card card-body">'.$codeField
    .'<h2 class="h5 mt-3">Cơ sở dữ liệu</h2>'
    .field('db_name', 'Tên cơ sở dữ liệu').field('db_user', 'Tài khoản cơ sở dữ liệu').field('db_pass', 'Mật khẩu cơ sở dữ liệu', 'password')
    .field('db_host', 'Máy chủ cơ sở dữ liệu', 'text', 'localhost', 'Để nguyên localhost, trừ khi nhà cung cấp hosting cho địa chỉ khác.')
    .'<h2 class="h5 mt-3">Tài khoản quản trị của bạn</h2>'
    .field('name', 'Họ tên').field('email', 'Email đăng nhập', 'email')
    .field('password', 'Mật khẩu', 'password', '', 'Ít nhất 10 ký tự, có chữ và số.').field('password2', 'Nhập lại mật khẩu', 'password')
    .'<details class="mb-3"'.(input('mail_host') !== '' ? ' open' : '').'><summary class="h5 mt-3">Gửi thư nhắc hạn (có thể bỏ qua)</summary>'
    .'<p class="text-secondary">Để trống thì website vẫn hiện nhắc hạn trên màn hình, chỉ không gửi email và không dùng được Quên mật khẩu.</p>'
    .field('mail_host', 'Máy chủ SMTP', 'text', '', 'Ví dụ smtp.gmail.com', false).field('mail_port', 'Cổng', 'text', '587', '', false)
    .field('mail_user', 'Tài khoản gửi thư', 'text', '', '', false).field('mail_pass', 'Mật khẩu gửi thư', 'password', '', 'Với Gmail, dùng Mật khẩu ứng dụng.', false)
    .field('mail_from', 'Địa chỉ người gửi', 'email', '', '', false).'</details>'
    .'<button class="btn btn-primary">Cài đặt</button></form>'
    .'<script>fetch("/kiem-tra-duong-dan").then(function (r) { return r.text(); }).then(function (t) { document.getElementById("rewrite").hidden = t === "ticket-ok"; }).catch(function () {});</script>');
