<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

// In ra tệp cấu hình cho mysql/mysqldump từ cấu hình Laravel, để mật khẩu không nằm trên dòng lệnh.
// Dùng: php scripts/db-client.php cnf | name | paused
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$db = config('database.connections.mysql');
echo match ($argv[1] ?? '') {
    'cnf' => sprintf("[client]\nhost=\"%s\"\nport=%d\nuser=\"%s\"\npassword=\"%s\"\ndefault-character-set=utf8mb4\n", $db['host'], $db['port'], $db['username'], addcslashes((string) $db['password'], '\\"')),
    'name' => $db['database'],
    'paused' => config('ticketing.mail.paused') ? 'yes' : 'no',
    'files' => Storage::disk('local')->path(''),
    default => exit(1),
};
