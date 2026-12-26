# Kết quả nghiệm thu bản thử

Ngày 26/12/2026, trên PHP 8.3.6, MySQL 8.0.46, Chrome. Dữ liệu giả. Người xây dựng tự chạy, **chưa có Support, kỹ thuật hay trưởng nhóm nghiệm thu**.

Chạy lại phần tự động: `php artisan test`.

| Mã | Kết quả | Cách kiểm |
|---|---|---|
| Ca A, B, C | Đạt | `WorkflowTest` đi từ nhập yêu cầu tới đóng, ca C mở lại vòng 2 |
| U01–U03 | Đạt | `IntakeTest`. Thử thêm hai lệnh tạo cùng khóa gửi đồng thời: chỉ có một mã |
| U04, U05, U07 | Đạt | `AssignmentTest` |
| U06 | Đạt | Hai phiên trình duyệt giao cùng lúc: một lệnh thành công, một lệnh báo xung đột. `AssignmentTest` kiểm phiên bản cũ |
| U08, U13 | Đạt | `WaitingAndTimerTest` |
| U09–U11 | Đạt | `MailTest` với máy chủ thư giả lập báo lỗi 451, 550 và ngắt kết nối. **Chưa thử với máy chủ SMTP thật** |
| U12 | Đạt | `WorkingTimeTest`, `SlaTest`, đủ năm ví dụ ở mục 6.3 |
| U14–U17 | Đạt | `WorkflowTest` |
| U18 | Đạt | `AccessTest`: trang, tìm kiếm, tệp, hộp thư, báo cáo, bản xuất |
| U19 | Đạt một phần | Từ chối sai định dạng và quá cỡ, giữ tệp chưa quét. **Chưa chạy với ClamAV thật** |
| U20 | Đạt | `ReportAndReminderTest` |
| U21 | Đạt | Chrome giả lập điện thoại 375 px: tạo, giao, nhận, ghi chú, kiểm thử, soạn, gửi, đóng, khôi phục nháp sau khi tải lại. **Chưa thử trên điện thoại thật và Safari** |
| U22 | Đạt | `ReportAndReminderTest` |
| U23 | Đạt | Sao lưu rồi phục hồi sang cơ sở dữ liệu khác, khớp số ticket, lịch sử, quyền, tệp và thông báo. Một thư đang chờ trong bản sao không bị gửi khi chạy worker và lịch. Việc tồn: `IntakeTest` |
| U24 | Đạt | `MailTest` |

## Kiểm tra giao diện

Mở các trang chính bằng tài khoản Support và quản trị viên ở 375, 768, 1024 và 1440 px: không tràn ngang, không có lỗi JavaScript.

## Lỗi tìm thấy và đã sửa trong lúc kiểm

- Nhiều người tạo ticket đúng cùng thời điểm có thể gặp lỗi khóa dữ liệu. Đã đổi cách cấp mã, 20 lệnh đồng thời đều thành công và không trùng mã.
- Support bị thu hồi quyền trên khách vẫn xem được ticket mình làm đầu mối. Đã chặn.
- Ô nhập “giờ gửi” và “bằng chứng” hiện sẵn khi chưa chọn ghi nhận thư ngoài. Đã ẩn.

## Chưa kiểm

PHP 8.5, MySQL 8.4, SMTP thật, ClamAV thật, cấu hình Nginx và Supervisor trong README, tải lớn dài ngày, và kiểm tra bảo mật độc lập.
