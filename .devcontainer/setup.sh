#!/usr/bin/env bash
# Cài bản dùng thử. Chạy lại an toàn: dữ liệu đã có được giữ nguyên.
# Thêm --reset để xóa hết và nạp lại dữ liệu mẫu.
set -euo pipefail
cd "$(dirname "$0")/.."

set_env() { # set_env TÊN GIÁ_TRỊ
    if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi
}

composer install --no-dev --no-interaction --prefer-dist --no-progress --quiet

if [ ! -f .env ]; then
    cp .env.example .env
    php artisan key:generate --force
    # Mật khẩu riêng cho từng bản thử, không dùng mật khẩu ghi trong README.
    set_env DEMO_PASSWORD "Thu-$(php -r 'echo bin2hex(random_bytes(5));')9a"
fi

url="http://localhost:8000"
secure=false
if [ -n "${CODESPACE_NAME:-}" ]; then
    url="https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
    secure=true
fi
set_env APP_ENV staging
set_env APP_DEBUG false
set_env APP_URL "$url"
set_env SESSION_SECURE_COOKIE "$secure"
set_env TRUSTED_PROXIES '*'
set_env DB_HOST "${DEMO_DB_HOST:-127.0.0.1}"
set_env DB_USERNAME ticket
set_env DB_PASSWORD ticket
# Bản thử không gửi thư ra ngoài, chỉ ghi vào storage/logs.
set_env MAIL_MAILER log
set_env TICKET_MFA_REQUIRED_ROLES ''
set_env TICKET_MFA_REQUIRED false
# Theo phiên bản mã nguồn đang có: bản không có tác vụ hàng đợi thì chạy trực tiếp.
set_env QUEUE_CONNECTION "$(grep '^QUEUE_CONNECTION=' .env.example | cut -d= -f2)"

bash .devcontainer/wait-db.sh

php artisan config:clear
if [ "${1:-}" = "--reset" ]; then
    php artisan migrate:fresh --force
else
    php artisan migrate --force || {
        echo "Không cập nhật được cấu trúc dữ liệu. Nếu dữ liệu đang có là của bản cũ và không cần giữ,"
        echo "chạy lệnh sau để xóa hết và nạp lại dữ liệu mẫu:"
        echo "  bash .devcontainer/setup.sh --reset && bash .devcontainer/run.sh"
        exit 1
    }
fi
# Chỉ nạp dữ liệu mẫu khi chưa có tài khoản nào, không đụng tới dữ liệu người thử đã nhập.
users=$(php artisan tinker --execute 'echo App\Models\User::count();' | tail -1)
if [ "$users" = "0" ]; then
    php artisan db:seed --class=DemoSeeder --force || {
        php artisan db:wipe --force # để lần sau nạp lại từ đầu
        exit 1
    }
fi
