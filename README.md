# Cánh Cam Ticket

Website cho team Support: ghi yêu cầu của khách từ email, điện thoại, Zalo, tổng hợp gửi dev, theo dõi trạng thái và nhắc hạn bảo trì, hosting, domain, SSL. Dev có tài khoản riêng, chỉ thấy phiếu của khách được giao và bấm Done khi xong.

[Hướng dẫn sử dụng](docs/huong-dan-su-dung.md)

Laravel 13, Blade, Bootstrap 5.3, MySQL hoặc MariaDB. Không cần Node.js, không cần tiến trình nền, chỉ cần một dòng cron.

## Yêu cầu máy chủ

| Thành phần | Phiên bản |
|---|---|
| PHP | 8.3 trở lên, có `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `xml`, `curl`. Chạy kiểm thử cần thêm `gd` |
| Cơ sở dữ liệu | MySQL 8.0 trở lên hoặc MariaDB 10.6 trở lên |
| Composer | 2 |

Bộ kiểm thử đã chạy trên PHP 8.3.6 với MariaDB 10.6.28, 10.11.14 và MySQL 8.0.46.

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

Mở <http://localhost:8000>. Ở cửa sổ khác, chạy `php artisan schedule:work` nếu muốn thử nhắc hạn. Mặc định `MAIL_MAILER=log`, thư chỉ ghi vào `storage/logs`.

`DemoSeeder` tạo ba khách giả và các tài khoản `admin@canhcam.example`, `support@canhcam.example`, dev `an@canhcam.example`, `binh@canhcam.example`, mật khẩu `CanhCam-Demo-2026`. Seeder này từ chối chạy trên production.

Chạy kiểm thử (dùng cơ sở dữ liệu `ticket_test`, dữ liệu trong đó bị xóa mỗi lần chạy):

```bash
php artisan test
```

## Đưa lên hosting không có SSH

`hosting/build-zip.sh <tệp zip đích>` đóng gói bản production từ commit hiện tại, có sẵn thư viện và trang cài đặt qua trình duyệt. Mã nguồn nằm trong `ticket-app`, ngoài thư mục web. Mỗi gói có một mã cài đặt riêng nên không đưa file zip lên kho này. [Hướng dẫn từng bước](docs/dua-len-hosting.md).

Gói cài từ zip không lưu đệm cấu hình, sửa `ticket-app/.env` là có hiệu lực ngay.

## Cài staging và production bằng dòng lệnh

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

4. Chạy `php artisan migrate --force`, rồi `php artisan db:seed --class=SetupSeeder --force` để tạo các mảng A, D, E, F.
5. Tạo quản trị viên đầu tiên: `php artisan ticket:create-admin ten@congty.vn --name="Họ tên"`. Lệnh hỏi mật khẩu tạm, lần đăng nhập đầu phải đổi.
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
    # CSS, JS đều gọi kèm ?v= theo phiên bản nên trình duyệt giữ lâu được.
    location ~ ^/(assets/|favicon\.svg$) { expires 1y; gzip on; gzip_types text/css application/javascript image/svg+xml; }
    location ~ \.php$ { return 404; }
    location ~ /\. { deny all; }
}
```

Trong PHP đặt `upload_max_filesize=10M`, `post_max_size=55M`, `max_file_uploads=20`.

### Cron

Cron của người dùng chạy web, dùng để gửi thư nhắc hạn trong khoảng 8:00 đến 17:30 và dọn ảnh cũ sau mỗi 30 ngày (`ticket:clean-images`, số ngày đặt ở `config/ticketing.php`, mục `image_days` và `image_cycle_days`):

```cron
* * * * * cd /var/www/ticket && php artisan schedule:run >> /dev/null 2>&1
```

Trang Cài đặt cho biết cron có đang chạy không, lần kiểm tra hạn gần nhất và có nút gửi thư thử.

### Chuyển từ bản đầy đủ trước đây

Cấu trúc dữ liệu khác hẳn nên không nâng cấp tại chỗ được. `php artisan migrate` sẽ dừng lại và báo nếu gặp dữ liệu của bản cũ. Nếu dữ liệu cũ chỉ là dữ liệu thử, chạy `php artisan migrate:fresh`, lệnh này **xóa toàn bộ dữ liệu**.

### Cập nhật phiên bản

```bash
scripts/backup.sh
php artisan down
git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan up
```

Để quay lại, chuyển mã về commit trước rồi phục hồi bản sao lưu vừa tạo. Không dùng `migrate:rollback` trên dữ liệu thật vì có thể xóa bảng.

## Biến môi trường riêng của ứng dụng

| Biến | Mặc định | Ý nghĩa |
|---|---|---|
| `TICKET_MFA` | `false` | `false` thì tắt hẳn xác thực hai lớp. `true` thì Support tự bật được ở trang Tài khoản và bảo mật |
| `TICKET_MFA_REQUIRED` | `false` | Khi `TICKET_MFA` bật, `true` thì mọi tài khoản Support phải bật xác thực hai lớp |
| `TICKET_OUTBOUND_PAUSED` | `false` | `true` thì dừng thư nhắc hạn |
| `TICKET_IP_CHECK` | `true` | `false` thì bỏ qua danh sách IP được phép trong trang Cài đặt, dùng khi lỡ khóa hết mọi người |
| `TRUSTED_PROXIES` | trống | IP của proxy đứng trước ứng dụng. Cần đặt đúng để giới hạn nhập sai mã tính theo IP thật |

Các biến còn lại trong `.env.example` là cấu hình chuẩn của Laravel. Thư nhắc hạn và thư đặt lại mật khẩu đi qua `MAIL_*`. Thử bằng nút Gửi thư thử cho tôi ở trang Cài đặt.

## Sao lưu và phục hồi

```cron
30 18 * * * cd /var/www/ticket && scripts/backup.sh /var/backups/ticket >> storage/logs/backup.log 2>&1
```

- Mỗi gói gồm dữ liệu MySQL, tệp đính kèm và mã SHA-256. Gói cũ hơn 30 ngày trong thư mục đích bị xóa, đổi bằng `BACKUP_KEEP_DAYS`, đặt `0` để giữ tất cả.
- Gói **chưa được mã hóa** và nằm cùng máy chủ. Hãy chép sang nơi khác có mã hóa.
- Lưu riêng `APP_KEY` trong kho bí mật. Mất khóa này thì tài khoản CMS, hosting của khách và support note không đọc được nữa.

Phục hồi, nên thử ở một máy khác trước. Cơ sở dữ liệu đích bị thay thế toàn bộ:

```bash
# .env: DB_DATABASE trỏ tới nơi phục hồi, TICKET_OUTBOUND_PAUSED=true
scripts/restore.sh /var/backups/ticket/ticket-20261226T183000Z.tar ten_co_so_du_lieu
```

Script chỉ chạy khi thư nhắc đang tạm dừng, để bản sao không nhắc lại các hạn cũ. Đối chiếu xong, đổi `TICKET_OUTBOUND_PAUSED=false` rồi chạy `php artisan optimize`.
