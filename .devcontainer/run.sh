#!/usr/bin/env bash
# Đưa bản thử về trạng thái chạy được: cài phần còn thiếu, bật website, in địa chỉ.
# Chạy tự động khi máy thử bật lên và khi mở cửa sổ. Chạy tay lúc nào cũng an toàn, dữ liệu được giữ.
cd "$(dirname "$0")/.." || exit 1

# Lúc máy bật và lúc mở cửa sổ có thể trùng nhau, lượt sau chờ lượt trước.
exec 9> /tmp/ticket-run.lock
flock 9

# Đang chạy đúng mã nguồn hiện tại. Vừa git pull thì phải cài và bật lại.
version=$(git rev-parse HEAD)
healthy() { [ "$(cat /tmp/ticket-version 2> /dev/null)" = "$version" ] && curl -fsS -m 10 -o /dev/null http://127.0.0.1:8000/login 2> /dev/null; }

diagnose() {
    echo
    echo "======== CHƯA CHẠY ĐƯỢC ($1) – hãy chụp từ dòng này trở xuống ========"
    timeout 5 php -r 'try { new PDO("mysql:host=" . (getenv("DEMO_DB_HOST") ?: "127.0.0.1") . ";dbname=ticket_canhcam", "ticket", "ticket"); echo "MySQL: OK\n"; } catch (Throwable $e) { echo "MySQL: ", $e->getMessage(), "\n"; }' || echo "MySQL: không trả lời"
    echo "Website: HTTP $(curl -s -m 10 -o /dev/null -w '%{http_code}' http://127.0.0.1:8000/login)"
    df -h . | tail -1
    echo "-- Cài đặt"; tail -n 12 /tmp/ticket-setup.log 2> /dev/null
    echo "-- Website"; tail -n 8 /tmp/ticket-web.log 2> /dev/null
    echo "-- Ứng dụng"; grep -h 'ERROR' storage/logs/*.log 2> /dev/null | tail -n 2 | cut -c1-300
    exit 1
}

if ! healthy; then
    echo "Đang chuẩn bị bản dùng thử, lần đầu mất khoảng một đến ba phút..."
    set -o pipefail
    bash .devcontainer/setup.sh 2>&1 | tee /tmp/ticket-setup.log || diagnose "cài đặt"
    pkill -f '^ticket-keep-'
    pkill -f 'artisan (serve|queue:work|schedule:work)'
    pkill -f 'php[0-9.]* -S 0.0.0.0:8000'
    sleep 1
    bash .devcontainer/start.sh 9>&- || diagnose "khởi động"
    echo "$version" > /tmp/ticket-version
fi
bash .devcontainer/info.sh
