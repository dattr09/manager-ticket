# Hướng dẫn sử dụng

Chỉ team Support có tài khoản đăng nhập. Dev mở phiếu bằng link và mã 6 số chung. Mọi giờ hiển thị theo giờ Việt Nam.

## Một yêu cầu đi qua các bước nào

| Trạng thái | Ý nghĩa | Ai đổi |
|---|---|---|
| Mới | Vừa ghi lại từ email, điện thoại, Zalo | Support |
| Đã gửi dev | Đã nằm trong tin tổng hợp gửi dev | Support, nút Đánh dấu đã gửi dev |
| Đang làm, Đang chờ | Dev đang xử lý, hoặc chờ khách, chờ quyền | Support |
| Dev đã xong | Dev đã bấm Done, cần báo lại khách | Dev |
| Đã phản hồi khách | Support đã trả lời khách | Support |
| Đã hủy | Không làm nữa. Dev không thấy ý này | Support |

## Support làm hằng ngày

1. **Ghi yêu cầu.** Bấm Thêm yêu cầu, dán link bất kỳ trên website của khách, kể cả trang con. Hệ thống hiện tên khách và chọn sẵn dev của khách, đổi được sang dev khác hoặc người trong team Support. Không có link thì gõ tên khách. Mỗi ý là một hàng ngang như bảng tính, khách gửi nhiều ý thì bấm + Thêm ý, hàng mới giữ deadline, mảng và người làm của hàng trên. Ảnh chụp Zalo dán thẳng bằng Ctrl+V vào ô của ý nào thì ảnh vào ý đó. Số thứ tự, ngày gửi và trạng thái Mới được đặt tự động. Kỹ thuật note và ghi chú ngắn khi gửi dev nhập ở trang chi tiết của ý.
   **Khách mới:** link chưa có trong hệ thống thì nhập tên khách ngay tại chỗ, hoặc bấm Nhập luôn PM, Account, Dev, tài khoản truy cập. Lưu khách xong sẽ quay lại yêu cầu đang viết dở, riêng ảnh đã chọn thì phải chọn lại.
2. **Gửi dev.** Vào Gửi dev, bỏ chọn ý chưa muốn gửi, bấm Sao chép tin rồi dán vào nhóm chat. Sau đó bấm Đánh dấu đã gửi dev. Tin được chia theo mảng A, D, E, F, mỗi dòng gồm khách, link, người làm, deadline gần nhất và số ý. Tên người trong tin là chữ thường, muốn báo cho họ thì gõ lại @ trong Google Chat.
3. **Phản hồi khách.** Khi dev bấm Done, yêu cầu hiện ở Phản hồi khách. Kiểm tra lại, chép tin mẫu gửi khách, rồi bấm Đã phản hồi khách. Chưa đạt thì ghi lý do và bấm Trả lại dev.
4. **Nhắc hạn.** Thêm hạn bảo trì, hosting, domain, SSL cho từng khách. Tới lúc cần nhắc, số đếm hiện cạnh Nhắc hạn trên menu và có thư gửi cho team. Gia hạn xong thì kiểm tra ngày mới rồi bấm Đã gia hạn.

## Link và mã cho dev

- Mỗi khách có một link riêng. Mọi link dùng chung một mã 6 số, xem ở trang Gửi dev.
- Bất kỳ ai trong team Support cũng đổi được mã. Đổi xong, mọi dev phải nhập mã mới. Nên đổi khi có người nghỉ việc hoặc rời nhóm chat.
- Nhập mã một lần dùng được 8 giờ, sau đó phải nhập lại.
- Tài khoản truy cập của khách chỉ hiện khi khách còn ý dev phải làm. Dev báo xong hết thì mục này tự đóng.
- Nhập sai 5 lần trên một trình duyệt thì phải chờ 15 phút.
- Link bị gửi nhầm thì vào trang khách, bấm Đổi link. Link cũ ngừng hoạt động ngay.
- Dev thấy: PM, Account, Dev của khách, nội dung, ảnh, support note, kỹ thuật note, deadline, người làm và tài khoản truy cập. Dev không thấy: ghi chú nội bộ, số điện thoại và email của khách.

## Tài khoản CMS, hosting của khách

Nhập ở trang khách, mục Tài khoản. Nội dung được mã hóa khi lưu, chỉ gửi xuống trình duyệt khi có người bấm xem, và mỗi lần xem được ghi vào nhật ký. Dev xem qua link thì nhật ký chỉ có địa chỉ IP, vì mã là mã chung.

Hãy để mật khẩu ở mục này. Support note cũng được mã hóa khi lưu, nhưng hiện ngay khi mở phiếu.

## Dev

Mở link, nhập mã 6 số, bấm Hiện tài khoản khi cần. Làm xong một ý thì kiểm tra tên của mình, ghi chú nếu có, rồi bấm Done. Bấm nhầm thì chọn Chưa xong, mở lại, trước khi Support phản hồi khách. Ý đã Done được xếp xuống cuối. Bấm vào ảnh để xem to ngay trên trang.

## Quản trị

Người có quyền quản trị thấy thêm trang Cài đặt: tài khoản team Support, email nhận nhắc hạn, câu mở đầu tin gửi dev, danh sách mảng và nhật ký.

**Giới hạn trong mạng nội bộ.** Nhập các IP được phép ở trang Cài đặt, mỗi dòng một địa chỉ hoặc một dải. Người ngoài danh sách không mở được trang đăng nhập lẫn link gửi dev. Để trống thì không giới hạn. Nếu lỡ bị khóa hết, đặt `TICKET_IP_CHECK=false` trong `.env`.

**Dọn ảnh.** Chỉ xóa ảnh tải lên quá 10 ngày, của yêu cầu đã phản hồi khách hoặc đã hủy. Ảnh của yêu cầu đang mở và các tệp PDF, Word, Excel luôn được giữ. Có hai cách:

- Thủ công: bấm nút Dọn ảnh ở trang Cài đặt, nơi có tổng dung lượng ảnh.
- Tự động: sau 30 ngày kể từ lần dọn gần nhất. Dọn thủ công thì đếm lại từ ngày đó.

Ảnh đã xóa chỉ còn trong bản sao lưu, nếu có.
