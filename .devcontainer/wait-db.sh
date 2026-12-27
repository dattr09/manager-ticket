#!/usr/bin/env bash
# MySQL cần một lúc để sẵn sàng sau khi máy thử bật lên.
echo "Chờ MySQL..."
for i in $(seq 1 90); do
    timeout 5 php -r 'new PDO("mysql:host=" . (getenv("DEMO_DB_HOST") ?: "127.0.0.1") . ";dbname=ticket_canhcam", "ticket", "ticket");' 2>/dev/null && break
    [ "$i" = 90 ] && { echo "MySQL chưa sẵn sàng sau 3 phút."; exit 1; }
    sleep 2
done
