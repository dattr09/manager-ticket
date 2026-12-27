#!/usr/bin/env bash
# MySQL cần một lúc để sẵn sàng sau khi máy thử bật lên.
echo "Chờ MySQL..."
for i in $(seq 1 90); do
    php -r 'new PDO("mysql:host=127.0.0.1;dbname=ticket_canhcam", "ticket", "ticket", [PDO::ATTR_TIMEOUT => 3]);' 2>/dev/null && break
    [ "$i" = 90 ] && { echo "MySQL chưa sẵn sàng sau 3 phút."; exit 1; }
    sleep 2
done
