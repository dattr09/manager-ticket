# Cánh Cam Ticket

Website nội bộ quản lý yêu cầu hỗ trợ website của khách: nhập thư, tạo và giao ticket, xử lý, kiểm thử, phản hồi khách, đóng hoặc mở lại, báo cáo. Khách trao đổi qua email, không đăng nhập.

- [Hướng dẫn sử dụng theo vai trò](docs/huong-dan-su-dung.md)
- [Kết quả nghiệm thu UAT](docs/nghiem-thu-uat.md)
- [Lựa chọn đã dùng cho bản thử và việc cần chốt](docs/quyet-dinh.md)

Laravel 13, Blade, Bootstrap 5.3, MySQL. Không cần Node.js.

## Yêu cầu máy chủ

| Thành phần | Phiên bản |
|---|---|
| PHP | 8.3 trở lên, có `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `xml`, `curl`. Chạy kiểm thử cần thêm `gd` |
| MySQL | 8.0.16 trở lên. Không dùng MariaDB vì hệ thống cần chỉ mục và ràng buộc của MySQL 8 |
| Composer | 2 |
| Tùy chọn | ClamAV (`clamdscan`) để quét mã độc trong tệp |

Bản này đã chạy thử trên PHP 8.3.6 và MySQL 8.0.46. Chưa chạy trên PHP 8.5 và MySQL 8.4 mà đặc tả đề xuất.

## Dùng thử trên mạng, miễn phí

Mở [GitHub Codespaces](https://codespaces.new/dattr09/manager-ticket?quickstart=1) bằng tài khoản có quyền vào kho này rồi bấm **Create codespace**. Lần đầu mất vài phút để cài PHP, MySQL và dữ liệu mẫu. Xong, cửa sổ Terminal hiện địa chỉ website, tài khoản và mật khẩu riêng của bản thử.

- Địa chỉ chỉ mở được với người tạo codespace. Muốn cho người khác xem, vào thẻ **Ports**, bấm chuột phải cổng 8000, chọn **Port Visibility → Public**. Ai có địa chỉ đều thấy trang đăng nhập, nên chỉ dùng dữ liệu giả và chuyển lại **Private** khi xong.
- Máy tự tắt sau khoảng 30 phút không dùng, dữ liệu vẫn còn. Bật lại ở [github.com/codespaces](https://github.com/codespaces). Codespace không mở trong 30 ngày sẽ bị GitHub xóa cùng dữ liệu.
- Nếu địa chỉ báo lỗi 502, chạy `bash .devcontainer/run.sh` trong Terminal. Lệnh này cài phần còn thiếu, bật lại website và giữ nguyên dữ liệu.
- Bản thử không gửi thư ra ngoài và không bắt buộc xác thực hai lớp. Cấu hình nằm trong `.devcontainer/`, không dùng cho production.

## Cài trên máy cá nhân

```sql
CREATE DATABASE ticket_canhcam CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE ticket_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```bash
composer install
cp .env.example .env            # điền DB_USERNAME, DB_PASSWORD
php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan serve
```

Mở <http://localhost:8000>. Ở cửa sổ khác, chạy `php artisan queue:work` để phát thư và `php artisan schedule:work` để nhắc hạn. Mặc định `MAIL_MAILER=log`, thư chỉ ghi vào `storage/logs`.

`DemoSeeder` tạo ba khách, ba ticket giả và các tài khoản `admin`, `support`, `support.b`, `pm`, `infra`, `wp`, `fe`, `be`, `design`, `tester`, `report` với đuôi `@canhcam.example`, mật khẩu `CanhCam-Demo-2026`. Tài khoản `admin` phải bật xác thực hai lớp ở lần đầu, để bỏ qua trên máy cá nhân hãy đặt `TICKET_MFA_REQUIRED_ROLES=` trống. Seeder này từ chối chạy trên production.

Chạy kiểm thử (dùng cơ sở dữ liệu `ticket_test`, dữ liệu trong đó bị xóa mỗi lần chạy):

```bash
php artisan test
```

## Cài staging và production

1. Tạo cơ sở dữ liệu và người dùng MySQL chỉ có quyền trên cơ sở dữ liệu đó.
2. Đưa mã nguồn lên, chạy `composer install --no-dev --optimize-autoloader`.
3. Tạo `.env` từ `.env.example`, chạy `php artisan key:generate`, rồi đặt:

   | Biến | Staging | Production |
   |---|---|---|
   | `APP_ENV` | `staging` | `production` |
   | `APP_DEBUG` | `false` | `false` |
   | `APP_URL` | địa chỉ HTTPS thật | địa chỉ HTTPS thật |
   | `SESSION_SECURE_COOKIE` | `true` | `true` |
   | `MAIL_MAILER` | `smtp` hoặc `log` | `smtp` |
   | `TICKET_MAIL_ALLOWED_RECIPIENTS` | các hộp thư kiểm thử | để trống |

4. Chạy `php artisan migrate --force`, rồi `php artisan db:seed --class=CatalogSeeder --force` để nạp 7 nhóm, 22 loại yêu cầu kèm checklist, 8 mẫu thư, lịch làm việc mẫu và ma trận quyền.
5. Tạo quản trị viên đầu tiên: `php artisan ticket:create-admin ten@congty.vn --name="Họ tên"`. Lệnh hỏi mật khẩu tạm. Lần đăng nhập đầu phải đổi mật khẩu và bật xác thực hai lớp.
6. Trỏ gốc web vào thư mục `public/`, **không** trỏ vào thư mục dự án. Cho tiến trình web quyền ghi `storage/` và `bootstrap/cache/`.
7. Tối ưu: `php artisan optimize`. Mỗi lần sửa `.env` phải chạy lại lệnh này.

Nginx:

```nginx
server {
    listen 443 ssl;
    server_name ticket.example.com;
    root /var/www/ticket/public;
    index index.php;
    client_max_body_size 55m;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ \.php$ { return 404; }
    location ~ /\. { deny all; }
}
```

Trong PHP đặt `upload_max_filesize=10M`, `post_max_size=55M`, `max_file_uploads=20`.

### Tác vụ nền

Cron của người dùng chạy web:

```cron
* * * * * cd /var/www/ticket && php artisan schedule:run >> /dev/null 2>&1
```

Worker bằng Supervisor:

```ini
[program:ticket-worker]
command=php /var/www/ticket/artisan queue:work --sleep=2 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=120
```

Hosting không chạy được tiến trình thường trực thì đặt `QUEUE_VIA_CRON=true`, cron ở trên sẽ tự chạy worker ngắn mỗi phút.

`php artisan ticket:health` trả mã khác 0 khi lịch, worker, thư, sao lưu hoặc đĩa có vấn đề. Nối lệnh này với công cụ giám sát của bạn. Màn hình **Tình trạng hệ thống** hiện cùng dữ liệu.

### Cập nhật phiên bản

```bash
scripts/backup.sh
php artisan down
git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```

Để quay lại, chuyển mã về commit trước rồi phục hồi bản sao lưu vừa tạo. Không dùng `migrate:rollback` trên dữ liệu thật vì có thể xóa bảng.

## Biến môi trường riêng của ứng dụng

| Biến | Mặc định | Ý nghĩa |
|---|---|---|
| `TICKET_MFA_REQUIRED_ROLES` | `admin` | Vai trò bắt buộc xác thực hai lớp, cách nhau bằng dấu phẩy: `admin`, `support`, `lead`, `handler`, `tester`, `reporter` |
| `TICKET_MAIL_ALLOWED_RECIPIENTS` | trống | Ngoài production, SMTP chỉ gửi tới các địa chỉ hoặc `@tên-miền` này |
| `TICKET_OUTBOUND_PAUSED` | `false` | `true` thì dừng mọi thư đi và nhắc hẹn |
| `TICKET_ATTACHMENT_SCANNER` | `signature` | `signature` chỉ kiểm tra định dạng. `clamav` quét mã độc, tệp bị giữ tới khi quét xong |
| `TICKET_CLAMAV_BINARY` | `clamdscan` | Đường dẫn chương trình quét |
| `QUEUE_VIA_CRON` | `false` | Chạy worker qua cron |
| `TRUSTED_PROXIES` | trống | IP của proxy đứng trước ứng dụng |

Các biến còn lại trong `.env.example` là cấu hình chuẩn của Laravel. Thư khách đi qua `MAIL_*`. Trước khi dùng, IT cần xác nhận tài khoản gửi, SPF, DKIM và DMARC, rồi thử bằng nút gửi thư kiểm tra ở Tình trạng hệ thống.

## Sao lưu và phục hồi

```cron
30 18 * * * cd /var/www/ticket && scripts/backup.sh /var/backups/ticket >> storage/logs/backup.log 2>&1
```

- Mỗi gói gồm dữ liệu MySQL, tệp đính kèm và mã SHA-256. Gói cũ hơn 30 ngày trong thư mục đích bị xóa, đổi bằng `BACKUP_KEEP_DAYS`, đặt `0` để giữ tất cả.
- Gói **chưa được mã hóa** và nằm cùng máy chủ. Hãy chép sang nơi khác có mã hóa.
- Lưu riêng `APP_KEY` trong kho bí mật. Mất khóa này thì mã xác thực hai lớp của mọi người không đọc được nữa.

Phục hồi, nên thử ở một máy khác trước. Cơ sở dữ liệu đích bị thay thế toàn bộ:

```bash
# .env: DB_DATABASE trỏ tới nơi phục hồi, TICKET_OUTBOUND_PAUSED=true
scripts/restore.sh /var/backups/ticket/ticket-20261226T183000Z.tar ten_co_so_du_lieu
```

Script chỉ chạy khi thư đi đang tạm dừng, nên thư còn nằm trong hàng đợi của bản sao không bị phát lại. Sau khi đối chiếu và xử lý các thư đang chờ, đổi `TICKET_OUTBOUND_PAUSED=false`, chạy `php artisan optimize`.
