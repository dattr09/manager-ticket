#!/usr/bin/env bash
# Cài bản dùng thử. Chạy lại an toàn: dữ liệu đã có được giữ nguyên.
# Thêm --reset để xóa hết và nạp lại dữ liệu mẫu.
set -euo pipefail
cd "$(dirname "$0")/.."

set_env() { # set_env TÊN GIÁ_TRỊ
    if grep -q "^$1=" .env; then sed -i "s|^$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi
}

composer install --no-dev --no-interaction --prefer-dist --no-progress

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
set_env DB_USERNAME ticket
set_env DB_PASSWORD ticket
# Bản thử không gửi thư ra ngoài, chỉ ghi vào storage/logs.
set_env MAIL_MAILER log
set_env TICKET_MFA_REQUIRED_ROLES ''

echo "Chờ MySQL..."
for i in $(seq 1 90); do
    php -r 'new PDO("mysql:host=127.0.0.1;dbname=ticket_canhcam", "ticket", "ticket");' 2>/dev/null && break
    [ "$i" = 90 ] && { echo "MySQL chưa sẵn sàng sau 3 phút."; exit 1; }
    sleep 2
done

php artisan config:clear
php artisan migrate --force
tickets=$(php artisan tinker --execute 'echo App\Models\Ticket::count();' | tail -1)
if [ "${1:-}" = "--reset" ] || [ "$tickets" = "0" ]; then
    php artisan migrate:fresh --force
    php artisan db:seed --class=DemoSeeder --force
fi
