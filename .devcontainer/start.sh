#!/usr/bin/env bash
# Chạy website và tác vụ nền mỗi lần máy thử bật lên.
set -euo pipefail
cd "$(dirname "$0")/.."

keep() { # keep TÊN LỆNH... : chạy nền, tự bật lại nếu dừng
    local name=$1
    shift
    # Tìm theo nhãn, không theo số tiến trình: số cũ có thể trùng tiến trình khác sau khi máy bật lại.
    if pgrep -f "^ticket-keep-$name " > /dev/null; then return; fi
    setsid nohup bash -c 'exec -a "$0 " bash -c "while true; do \"\$@\"; sleep 2; done" "$0" "$@"' "ticket-keep-$name" "$@" \
        > "/tmp/ticket-$name.log" 2>&1 < /dev/null &
}

bash .devcontainer/wait-db.sh

export PHP_CLI_SERVER_WORKERS=4
keep web php artisan serve --host=0.0.0.0 --port=8000 --no-reload
[ -d app/Jobs ] && keep queue php artisan queue:work --sleep=2 --max-time=3600
keep schedule php artisan schedule:work

for _ in $(seq 1 60); do
    curl -fsS -o /dev/null http://127.0.0.1:8000/login 2>/dev/null && exit 0
    sleep 1
done
echo "Website chưa phản hồi, xem /tmp/ticket-web.log"
exit 1
