#!/usr/bin/env bash
# Phục hồi một gói sao lưu vào cơ sở dữ liệu đang cấu hình trong .env.
# Dùng: scripts/restore.sh <gói.tar> <tên cơ sở dữ liệu đích>
# TOÀN BỘ dữ liệu hiện có trong cơ sở dữ liệu đích bị thay thế. Tệp đính kèm được thêm vào, không xóa tệp đang có.
set -euo pipefail
umask 077
[ $# -eq 2 ] || { sed -n '2,4p' "$0"; exit 2; }
archive="$(realpath "$1")"
cd "$(dirname "$0")/.."

name="$(php scripts/db-client.php name)"
[ "$2" = "$name" ] || { echo "Tên đã gõ ($2) khác cơ sở dữ liệu trong cấu hình ($name). Dừng lại để tránh ghi nhầm." >&2; exit 1; }
# Hàng đợi trong bản sao có thể còn thư chưa gửi. Phải khóa thư đi trước khi có dữ liệu.
[ "$(php scripts/db-client.php paused)" = yes ] || { echo 'Đặt TICKET_OUTBOUND_PAUSED=true trong .env (và chạy lại php artisan config:cache nếu có dùng) rồi thử lại.' >&2; exit 1; }

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
tar -C "$work" -xf "$archive"
bundle="$(find "$work" -mindepth 1 -maxdepth 1 -type d -name 'ticket-*')"
(cd "$bundle" && sha256sum --quiet -c SHA256SUMS)
php scripts/db-client.php cnf > "$work/my.cnf"
files="$(php scripts/db-client.php files)"

mysql --defaults-extra-file="$work/my.cnf" -e "DROP DATABASE IF EXISTS \`$name\`; CREATE DATABASE \`$name\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gunzip -c "$bundle/database.sql.gz" | mysql --defaults-extra-file="$work/my.cnf" "$name"
mkdir -p "$files"
tar -C "$files" --skip-old-files -xzf "$bundle/attachments.tar.gz"
php artisan migrate --force
php artisan ticket:verify-files
echo "Đã phục hồi vào $name. Thư đi và nhắc hẹn đang tạm dừng cho tới khi bỏ TICKET_OUTBOUND_PAUSED."
