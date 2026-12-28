#!/usr/bin/env bash
# Đóng gói bản production để đưa lên hosting bằng File Manager, không cần SSH hay Composer.
# Dùng: hosting/build-zip.sh <tệp zip đích, chưa tồn tại>. Chỉ lấy mã đã commit. Mỗi gói có một mã cài đặt riêng.
set -euo pipefail
repo="$(cd "$(dirname "$0")/.." && pwd)"
out="$(realpath -m "${1:?Thiếu đường dẫn tệp zip đích}")"
[ ! -e "$out" ] || { echo "Tệp đã tồn tại: $out" >&2; exit 1; }
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT
mkdir "$work/ticket-app" "$work/public_html"
# Quyền chuẩn của hosting, không phụ thuộc umask của máy đóng gói.
umask 022

git -C "$repo" archive HEAD app artisan bootstrap composer.json composer.lock config database lang resources routes scripts storage \
    ':(exclude)database/seeders/DemoSeeder.php' | tar -x -C "$work/ticket-app"
git -C "$repo" archive HEAD:public | tar -x -C "$work/public_html"
# Đè index.php của mã nguồn bằng bản tìm ticket-app ở ngoài thư mục web, và thêm trang cài đặt.
git -C "$repo" archive HEAD:hosting/public | tar -x -C "$work/public_html"

composer install -d "$work/ticket-app" --no-dev --classmap-authoritative --no-interaction --quiet
php -r 'echo implode("-", str_split(bin2hex(random_bytes(8)), 4)), "\n";' > "$work/ticket-app/MA-CAI-DAT.txt"
git -C "$repo" log -1 --format='%h %cs' > "$work/ticket-app/PHIEN-BAN.txt"
find "$work/ticket-app" "$work/public_html" \( -type d -exec chmod 755 {} + \) -o \( -type f -exec chmod 644 {} + \)

mkdir -p "$(dirname "$out")"
(cd "$work" && zip -qr "$out" ticket-app public_html)
echo "$out"
