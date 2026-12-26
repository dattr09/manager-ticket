# Hướng dẫn sử dụng

Mọi giờ hiển thị và nhập theo giờ Việt Nam. Nút chỉ hiện khi bạn có quyền và ticket đang ở đúng bước. Khi báo “ticket vừa được người khác cập nhật”, tải lại trang, chữ bạn đã gõ được giữ làm bản nháp trên máy đó. Tệp đã chọn thì phải chọn lại.

## Các bước của ticket

| Bước | Ai làm tiếp | Lệnh chính |
|---|---|---|
| Mới | Support | Giao việc |
| Chờ nhận | Người được giao | Nhận việc hoặc Trả lại |
| Đã nhận | Người xử lý | Bắt đầu |
| Đang xử lý | Người xử lý | Chuyển kiểm thử, Đặt chờ |
| Đang chờ | Người đặt chờ và Support | Tiếp tục khi đã đủ thông tin |
| Đang kiểm thử | Người kiểm thử | Ghi kết quả kiểm, rồi Xác nhận đạt hoặc Trả sửa |
| Chờ Support phản hồi | Support | Gửi kết quả |
| Chờ khách xác nhận | Support | Đóng ticket hoặc Mở lại |

## Support

1. **Ghi nhận thư.** Vào Hộp thư, bấm Ghi nhận thư đến, chép nội dung và ghi đúng giờ hộp thư nhận. Chưa rõ website thì để trống, thư nằm ở Cần xác minh cho tới khi bạn chọn.
2. **Tạo ticket** từ thư. Chọn website, khách hàng tự điền. Thư có nhiều yêu cầu thì thêm từng hạng mục và giữ số thứ tự của khách.
3. **Giao việc.** Chọn nhóm và người. Một lần bấm sẽ tạo lượt giao, thông báo và email nội bộ. Thư này không gửi cho khách.
4. **Trả lời khách.** Bấm Phản hồi, chọn mẫu, điền các chỗ `{{...}}` còn trống, Xem trước, kiểm tra người nhận rồi Xác nhận gửi. Nếu đã gửi từ hộp thư, đánh dấu “chỉ ghi nhận” để không gửi lần hai.
5. **Gửi kết quả.** Chọn loại thư Kết quả xử lý. Chỉ khi máy chủ thư chấp nhận, ticket mới sang Chờ khách xác nhận.
6. **Khách trả lời.** Ghi nhận thư, gắn vào ticket và chọn loại thư. Thư bổ sung hoặc báo còn lỗi phải được đánh dấu đã xử lý trước khi đóng.
7. **Đóng.** Khung Điều kiện đóng cho biết còn thiếu gì. Khách im lặng thì lập phiếu duyệt “Đóng không có xác nhận” để trưởng nhóm quyết định.
8. **Mở lại** khi cùng vấn đề còn hoặc tái diễn. Yêu cầu mới thì tạo ticket mới.

**Thư gửi lỗi.** Mở thư trong tab Trao đổi. “Gửi lỗi” là chưa gửi được, có thể gửi lại. “Chưa rõ kết quả” là mất kết nối giữa chừng: tìm trong hộp thư đã gửi trước, rồi chọn đã gửi hoặc chưa gửi. Hệ thống không tự gửi lại loại này.

**Cuối ca**, xem Tổng quan: Chưa giao, Chưa nhận, Khách vừa trả lời, Sắp trễ, Gửi thư lỗi, Chờ đến hẹn.

## Người xử lý

1. Mở Việc của tôi, vào ticket rồi Nhận việc. Không đúng việc thì Trả lại kèm lý do.
2. Bấm Bắt đầu và bấm giờ. Mỗi người chỉ có một bộ đếm chạy. Quên bấm thì dùng Nhập bù trong tab Giờ làm.
3. Làm theo checklist của hạng mục. Bước không phù hợp thì ghi không áp dụng kèm lý do để Support hoặc trưởng nhóm duyệt.
4. Ghi mọi lần triển khai ở tab Duyệt và thay đổi. Thay đổi rủi ro cao phải có bản sao lưu và cách hoàn tác.
5. Cần nhóm khác thì bấm Đề nghị chuyển nhóm, ghi điều đã kiểm tra. Support là người chuyển.
6. Chuyển kiểm thử: ghi đã đổi gì, cách kiểm và chọn người kiểm.

Không dán mật khẩu vào ticket. Hệ thống che các đoạn nghi là bí mật nhưng không bắt được mọi trường hợp.

## Người kiểm thử

Ghi kết quả từng hạng mục với môi trường, kết quả thực tế và bằng chứng. Ticket lỗi trên production phải được kiểm trên production, đạt trên staging chưa đủ. Mọi hạng mục bắt buộc đạt thì Xác nhận đạt. Chưa đạt thì Trả sửa kèm bước tái hiện. Có bản triển khai mới thì kết quả cũ hết hiệu lực và phải kiểm lại.

## Trưởng nhóm, PM

- Tổng quan có bảng tải theo người và các việc quá hạn. Báo cáo có khối lượng, SLA, giờ công, thời gian chờ và chất lượng.
- Duyệt nội bộ ở tab Duyệt và thay đổi, bấm Ghi quyết định. Báo giá phải có quyết định của khách. Đổi giá hoặc phạm vi thì Lập bản mới và xin duyệt lại.
- Duyệt phút tính phí ở tab Giờ làm.

## Quản trị viên

- **Tài khoản:** tạo người dùng, vai trò, nhóm, phạm vi khách và hạn quyền. Quản trị viên không mặc nhiên xem được ticket.
- **SLA và lịch làm:** đặt ca, ngày nghỉ, ngày làm bù. Chính sách mới ở trạng thái chờ duyệt, duyệt xong mới áp dụng cho ticket tạo sau đó. Gắn chính sách cho khách hoặc dịch vụ trong hồ sơ của họ.
- **Danh mục và mẫu:** sửa checklist và mẫu thư tạo phiên bản mới, ticket cũ giữ nguyên.
- **Tình trạng hệ thống:** xem hằng ngày. Có dòng “Cần xem” thì chuyển IT.
- **Nhật ký:** đăng nhập, đổi quyền, tải tệp, xuất báo cáo.
