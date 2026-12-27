#!/usr/bin/env bash
# Sao lưu cơ sở dữ liệu và tệp đính kèm vào một gói có mã kiểm tra.
# Dùng: scripts/backup.sh [thư mục đích]   (mặc định: storage/backups)
# BACKUP_KEEP_DAYS: số ngày giữ gói cũ trong thư mục đích, mặc định 30. Đặt 0 để không tự xóa.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."

dest="${1:-storage/backups}"
keep="${BACKUP_KEEP_DAYS:-30}"
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -p "$dest"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

php scripts/db-client.php cnf > "$work/my.cnf"
name="$(php scripts/db-client.php name)"
files="$(php scripts/db-client.php files)"
mkdir -p "$work/ticket-$stamp"

# Chụp dữ liệu trước, tệp sau: tệp chỉ được thêm mới nên mọi tệp mà dữ liệu nhắc tới đều có trong gói.
# Tùy chọn này chỉ có ở MySQL, MariaDB báo lỗi nếu truyền vào.
gtid=()
if mysqldump --help 2> /dev/null | grep -q set-gtid-purged; then gtid=(--set-gtid-purged=OFF); fi
mysqldump --defaults-extra-file="$work/my.cnf" --single-transaction --quick --routines --triggers --no-tablespaces "${gtid[@]}" "$name" \
    | gzip > "$work/ticket-$stamp/database.sql.gz"
mkdir -p "$files/attachments"
tar -C "$files" -czf "$work/ticket-$stamp/attachments.tar.gz" attachments
(cd "$work/ticket-$stamp" && sha256sum database.sql.gz attachments.tar.gz > SHA256SUMS)

tar -C "$work" -cf "$dest/.ticket-$stamp.partial" "ticket-$stamp"
mv "$dest/.ticket-$stamp.partial" "$dest/ticket-$stamp.tar"

if [ "$keep" -gt 0 ]; then
    find "$dest" -maxdepth 1 -type f -name 'ticket-????????T??????Z.tar' -mtime "+$keep" -delete
fi
echo "$dest/ticket-$stamp.tar"
