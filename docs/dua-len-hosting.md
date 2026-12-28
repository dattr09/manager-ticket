# Đưa website lên hosting

Làm hoàn toàn trên trình duyệt, không cần gõ lệnh. Các bước viết theo CyberPanel. Tên nút có thể hơi khác tùy phiên bản.

## Cần có trước

- Một tên miền phụ riêng, ví dụ `ticket.tencongty.vn`, đã trỏ bản ghi A về IP của máy chủ.
- Hosting có PHP 8.3 trở lên và MariaDB 10.6 trở lên, hoặc MySQL 8.0 trở lên. Trang cài đặt tự kiểm tra và báo nếu thiếu.
- File `ticket-production.zip`.

**Không giải nén vào thư mục của website WordPress đang chạy.** Gói zip có tệp `index.php` và `.htaccess`, sẽ ghi đè lên tệp của WordPress. Hãy tạo website mới như bước 1.

## Các bước

### 1. Tạo website

Vào **Websites → Create Website**. Nhập tên miền phụ ở ô Domain, chọn **PHP 8.3**, rồi bấm **Create Website**. Tạo thành một website riêng, không tạo dạng Child Domain bên trong website WordPress.

### 2. Cấp SSL

Vào **SSL → Manage SSL**, chọn tên miền vừa tạo, bấm **Issue SSL**. Website lưu mật khẩu của khách nên trang cài đặt chỉ chạy khi có https.

### 3. Tạo cơ sở dữ liệu

Vào **Databases → Create Database**, chọn website vừa tạo, đặt tên, tài khoản và mật khẩu. CyberPanel có thể tự thêm phần đầu vào tên. Hãy chép lại **tên đầy đủ** của cơ sở dữ liệu và tài khoản, cùng mật khẩu.

### 4. Tải lên và giải nén

1. Vào **Websites → List Websites**, mở **File Manager** của website vừa tạo.
2. Đứng ở thư mục gốc của website, nơi **nhìn thấy** thư mục `public_html`. Không vào bên trong `public_html`.
3. Bấm **Upload**, chọn `ticket-production.zip`.
4. Bấm chuột phải vào file zip, chọn **Extract**, giải nén ngay tại thư mục đó.
5. Kiểm tra: `ticket-app` nằm **cạnh** `public_html`, và trong `public_html` có `caidat.php`.
6. Xóa file zip. Nếu trong `public_html` có `index.html` mặc định của CyberPanel thì xóa luôn.

### 5. Chạy trang cài đặt

1. Trong File Manager, mở `ticket-app/MA-CAI-DAT.txt` và chép mã trong đó.
2. Mở `https://` + tên miền của bạn. Trang cài đặt tự hiện ra.
3. Nhập mã, thông tin cơ sở dữ liệu ở bước 3 và tài khoản quản trị của bạn. Phần gửi thư có thể bỏ qua.
4. Bấm **Cài đặt** và chờ tới khi hiện "Đã cài xong". Trang cài đặt tự xóa sau đó.

### 6. Tạo Cron Job

Cron dùng để gửi thư nhắc hạn và dọn ảnh cũ. Màn hình "Đã cài xong" có sẵn câu lệnh đúng với máy chủ của bạn.

Vào **Websites → List Websites**, mở trang quản lý của website, chọn **Cron Jobs**, bấm dấu cộng. Để cả năm ô thời gian là `*`, dán câu lệnh rồi lưu.

Lỡ đóng trang thì dùng câu lệnh này, thay tên miền:

```
/usr/local/lsws/lsphp83/bin/php /home/ticket.tencongty.vn/ticket-app/artisan schedule:run >/dev/null 2>&1
```

Sau vài phút, trang **Cài đặt** trong website cho biết cron có đang chạy hay không.

### 7. Kiểm tra và bàn giao

- Đăng nhập, thêm thử một yêu cầu có ảnh.
- Vào **Cài đặt** tạo tài khoản cho các bạn trong team Support và cho từng dev.
- Mở link gửi dev bằng cửa sổ ẩn danh, đăng nhập bằng một tài khoản dev, bấm Done.

## Chỉ cho mạng nội bộ truy cập

Làm sau khi đã cài xong và đăng nhập được, từ một máy **đang dùng mạng công ty**.

1. Đăng nhập bằng tài khoản quản trị, vào **Cài đặt**, tìm mục **Giới hạn trong mạng nội bộ**.
2. Trang hiện sẵn IP bạn đang dùng. So với IP tĩnh của công ty, nếu khớp thì nhập vào ô, ví dụ `203.0.113.5 # Văn phòng`.
3. Có thêm chi nhánh, VPN hoặc người làm ở nhà thì mỗi địa chỉ một dòng.
4. Bấm **Lưu danh sách IP**, rồi thử mở website bằng 4G trên điện thoại. Phải thấy dòng "Website chỉ mở trong mạng nội bộ".

Giới hạn áp dụng cho cả dev, nên dev làm ngoài văn phòng cũng cần có IP trong danh sách. Website không cho lưu danh sách thiếu IP của chính người đang lưu. Việc gia hạn SSL và Cron Job không bị ảnh hưởng.

**Lỡ bị khóa hết, ví dụ công ty đổi IP:** mở File Manager, sửa tệp `ticket-app/.env`, đặt dòng `TICKET_IP_CHECK="false"` (chưa có thì thêm vào cuối tệp). Vào website sửa lại danh sách, rồi đổi thành `"true"`.

### Chặn thêm bằng .htaccess

Chặn ngay tại máy chủ, dùng cùng với danh sách trong Cài đặt. Dán lên trên cùng của `public_html/.htaccess`, mỗi IP một dòng, dấu chấm viết thành `\.`:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REMOTE_ADDR} !^203\.0\.113\.5$
    # Để SSL tự gia hạn được
    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
    RewriteRule ^ - [F,L]
</IfModule>
```

OpenLiteSpeed chỉ đọc lại `.htaccess` khi khởi động lại, và bỏ qua `Require ip`. Gói cập nhật có thể ghi đè tệp này, khi đó phải dán lại.

Đoạn trên chỉ dành cho tên miền trỏ thẳng về máy chủ. Khi chạy qua Cloudflare phải kiểm tra cả hai: kết nối đến từ dải IP của Cloudflare, và `CF-Connecting-IP` nằm trong danh sách. OpenLiteSpeed có thể thay `REMOTE_ADDR` bằng IP trong header do bất kỳ ai gửi, khi đó IP kết nối thật nằm ở `%{ENV:PROXY_REMOTE_ADDR}`. Nhớ thêm cả dải IPv6 của công ty, xem IP đang dùng ở `/cdn-cgi/trace`.

## Khi gặp lỗi

| Hiện tượng | Cách xử lý |
|---|---|
| "Hosting chưa sẵn sàng" | Làm theo từng dòng trên trang rồi tải lại |
| "Không tìm thấy thư mục ticket-app" | Đã giải nén sai chỗ. `ticket-app` phải nằm cạnh `public_html`, không nằm bên trong |
| "Không ghi được vào thư mục" | Trong File Manager bấm **Fix Permissions**, rồi tải lại |
| Trang chủ mở được nhưng trang khác báo 404 | Vào trang quản lý website, mở **Rewrite Rules**, bấm Save. Chưa được thì khởi động lại LiteSpeed |
| Vẫn thấy trang mặc định của CyberPanel | Xóa `public_html/index.html` |
| Không kết nối được cơ sở dữ liệu | Kiểm tra tên và tài khoản đã có đủ phần đầu CyberPanel tự thêm chưa |
| Trang trắng hoặc lỗi 500 | Gửi tệp mới nhất trong `ticket-app/storage/logs` cho người hỗ trợ kỹ thuật |

## Hosting dùng cPanel

Các bước giống trên. Tạo tên miền phụ ở mục **Domains**, chọn PHP 8.3 ở **MultiPHP Manager** hoặc **Select PHP Version**, tạo cơ sở dữ liệu ở **MySQL Databases** và nhớ gán tài khoản vào cơ sở dữ liệu với **All Privileges**.

Khác một điểm: thư mục web của tên miền phụ thường không phải `public_html`. Tạo một thư mục tạm, giải nén vào đó, chuyển `ticket-app` ra thư mục gốc của tài khoản, rồi chuyển **các tệp bên trong** `public_html` của gói vào thư mục web của tên miền phụ. Bật **Show Hidden Files** để thấy `.htaccess` và `.user.ini`.

## Sao lưu

- Bật sao lưu định kỳ cho website trong mục **Backup** của CyberPanel. Bản sao lưu phải có cả cơ sở dữ liệu và thư mục `ticket-app`. Nên tải một bản về nơi khác.
- Cất riêng một bản của tệp `ticket-app/.env` ở nơi an toàn. Tệp này chứa khóa `APP_KEY`. Mất khóa thì không đọc lại được mật khẩu của khách đã lưu. Không gửi tệp này cho ai.

## Cập nhật phiên bản sau này

1. Sao lưu.
2. Tải file zip mới lên và giải nén đè đúng chỗ như bước 4. Dữ liệu, ảnh và tệp `.env` được giữ nguyên.
3. Mở `https://` + tên miền + `/caidat.php`, nhập mã mới trong `ticket-app/MA-CAI-DAT.txt`, bấm **Cập nhật**.
