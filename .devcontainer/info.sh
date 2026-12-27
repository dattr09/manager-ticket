#!/usr/bin/env bash
cd "$(dirname "$0")/.."
value() { grep "^$1=" .env | cut -d= -f2-; }
if grep -q "'infra'" database/seeders/DemoSeeder.php; then
    accounts='support@canhcam.example     tiếp nhận, giao việc, trả lời khách
              pm@canhcam.example          trưởng nhóm, duyệt, báo cáo
              infra@canhcam.example       người xử lý (có sẵn việc được giao)
              tester@canhcam.example      người kiểm thử
              admin@canhcam.example       quản trị'
else
    accounts='support@canhcam.example     nhân viên Support
              admin@canhcam.example       quản trị'
fi
cat <<T

  ============ CÁNH CAM TICKET – BẢN DÙNG THỬ ============

  Địa chỉ   : $(value APP_URL)
  Mật khẩu  : $(value DEMO_PASSWORD)   (dùng chung cho mọi tài khoản mẫu)

  Tài khoản : $accounts

  Thư chỉ ghi vào nhật ký, không gửi ra ngoài.
  Nạp lại dữ liệu mẫu từ đầu: bash .devcontainer/setup.sh --reset

  ========================================================

T
