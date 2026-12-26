# Lựa chọn của bản thử và việc cần chốt

Mục 17 của đặc tả còn các điểm chưa chốt. Bản này dùng phương án thử trong tài liệu. Các mục dưới đều đổi được bằng cấu hình hoặc trong phần Quản trị, trừ khi ghi khác.

| Nội dung | Đang dùng | Cách đổi | Người nên chốt |
|---|---|---|---|
| Người dùng | Chỉ nội bộ, khách qua email | Cổng khách hàng là phần phát triển thêm | Support và quản lý |
| Nhận thư | Nhập tay | Đồng bộ hộp thư là phần phát triển thêm | IT và Support |
| Gửi thư | Mặc định chỉ ghi nhật ký, chưa gửi thật | `MAIL_*` trong `.env` | IT |
| SLA | Production không có chính sách nào. Bản demo có một chính sách minh họa theo số giả định, không lấy từ hợp đồng | SLA và lịch làm | PM, đầu mối hợp đồng |
| Lịch làm việc | Thứ Hai đến thứ Sáu, 08:30–12:00 và 13:00–17:00, chưa có ngày lễ | SLA và lịch làm | Quản lý |
| Đóng ticket | Cần khách xác nhận hoặc phiếu duyệt nội bộ. Không tự đóng | Tự đóng là phần phát triển thêm | Trưởng nhóm Support |
| Xác thực hai lớp | Bắt buộc với quản trị viên | `TICKET_MFA_REQUIRED_ROLES` | IT |
| Quét tệp | Kiểm tra định dạng, chưa quét mã độc | `TICKET_ATTACHMENT_SCANNER=clamav` | IT |
| Người duyệt chi phí, production, ngoại lệ | Khách duyệt báo giá. Vai trò Trưởng nhóm / PM duyệt nội bộ | Vai trò và quyền | PM |
| Hạn nhận việc, ngưỡng nhắc, hạn mở bộ đếm | Theo `config/ticketing.php`, nhắc SLA ở 75%, 90% và khi quá hạn | Sửa tệp cấu hình | Support |
| Sao lưu | Script chạy theo cron, giữ 30 ngày, chưa mã hóa | Cron và `BACKUP_KEEP_DAYS` | IT |
| Thời hạn giữ dữ liệu ticket và nhật ký | Không tự xóa | Cần chốt trước khi viết lệnh dọn | Quản lý dữ liệu |

## Quy ước do người xây dựng chọn khi đặc tả chưa nói rõ

- Support mất quyền trên một khách thì không còn thấy ticket của khách đó, kể cả ticket mình làm đầu mối. Quyền theo khách phải thu hồi được ngay.
- Người xử lý chỉ thấy ticket đang được giao. Chuyển sang người khác thì người cũ mất quyền xem, trừ khi được thêm làm người phối hợp.
- Thay đổi ghi nhận sau khi đã gửi kết quả làm kết quả kiểm cũ hết hiệu lực và chặn đóng.
- Tệp tải lên luôn ở phạm vi nội bộ cho tới khi Support cho phép gửi ra ngoài.

## Chưa có trong bản này

Các phần thuộc chặng 5–7 của đặc tả cần người vận hành hoặc dữ liệu thật: chạy thử với đội, nhập danh bạ thật và việc tồn, giám sát trên máy chủ thật, đồng bộ hộp thư, cổng khách hàng. Danh bạ và ticket tồn hiện nhập qua giao diện, chưa có công cụ nhập hàng loạt từ bảng tính.
