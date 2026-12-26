<?php

// Mẫu thư M01–M08 (mục 8.3 của đặc tả): mã => [tên, loại thư, nội dung]
return [
    'M01' => ['Xác nhận tiếp nhận', 'ack', <<<'MAIL'
Dear {{xung_ho}},

Team Support đã tiếp nhận yêu cầu {{tom_tat}} trên website {{domain}} và ghi nhận với mã {{ticket_code}}.

Team đang kiểm tra và sẽ cập nhật đến {{xung_ho}} trước {{hen_cap_nhat}}.

Cảm ơn {{xung_ho}}.
MAIL],
    'M02' => ['Xin thông tin hoặc quyền còn thiếu', 'info_request', <<<'MAIL'
Dear {{xung_ho}},

Team đã kiểm tra {{phan_da_kiem_tra}}. Để tiếp tục kiểm tra {{chuc_nang}}, nhờ {{xung_ho}} hỗ trợ {{thong_tin_hoac_quyen_can_thiet}} trên {{moi_truong}}.

Nếu cần cấp quyền, {{xung_ho}} có thể mời tài khoản {{tai_khoan_cong_viec}} với quyền {{pham_vi}} đến {{ngay_het_han}}. Team sẽ báo lại khi kiểm tra xong để thu hồi quyền.

Cảm ơn {{xung_ho}}.
MAIL],
    'M03' => ['Phối hợp di dời website', 'migration', <<<'MAIL'
Dear {{xung_ho}},

Cánh Cam dự kiến di dời website {{domain}} trong khoảng {{khung_gio}}. Nhờ {{xung_ho}} xác nhận đơn vị đang quản lý Domain/DNS và lựa chọn cấp quyền cho Team hoặc để bộ phận IT cập nhật bản ghi theo hướng dẫn của Team.

Nhờ {{xung_ho}} tạm ngưng cập nhật nội dung trong khoảng thời gian trên. Team sẽ kiểm tra website, SSL và biểu mẫu, sau đó thông báo thời điểm có thể cập nhật trở lại.

Cảm ơn {{xung_ho}}.
MAIL],
    'M04' => ['Cập nhật yêu cầu nhiều hạng mục', 'progress', <<<'MAIL'
Dear {{xung_ho}},

Team xin cập nhật tiến độ trên website {{domain}}.

1. {{muc_da_xong}} — Đã kiểm tra tại {{url_kiem_tra}}.
2. {{muc_dang_lam}} — Team đang {{viec_tiep_theo}} và sẽ cập nhật trước {{hen_cap_nhat}}.
3. {{muc_can_xac_nhan}} — Nhờ {{xung_ho}} xác nhận {{noi_dung_can_xac_nhan}}.

Cảm ơn {{xung_ho}}.
MAIL],
    'M05' => ['Báo giá phát sinh', 'quote', <<<'MAIL'
Dear {{xung_ho}},

Sau khi đối chiếu phạm vi dịch vụ, Team xin gửi phương án cho hạng mục {{hang_muc}} theo báo giá {{ma_va_phien_ban}}. Thời gian dự kiến là {{thoi_luong}} kể từ khi {{dieu_kien_bat_dau}}.

Nhờ {{xung_ho}} kiểm tra và xác nhận các hạng mục đồng ý triển khai để Team sắp xếp lịch.

Cảm ơn {{xung_ho}}.
MAIL],
    'M06' => ['Phản hồi kết quả và mời nghiệm thu', 'result', <<<'MAIL'
Dear {{xung_ho}},

Team đã hoàn tất {{noi_dung}} trên {{moi_truong}} của website {{domain}}.

{{nguyen_nhan_da_xac_minh_neu_co}} Team đã {{cach_xu_ly}} và kiểm tra lại với kết quả {{ket_qua}}.

Nhờ {{xung_ho}} kiểm tra tại {{url_kiem_tra}} theo các bước {{huong_dan}} và phản hồi giúp Team. Nếu vẫn gặp lỗi, nhờ {{xung_ho}} gửi thời điểm và ảnh chụp để Team đối chiếu.

Cảm ơn {{xung_ho}}.
MAIL],
    'M07' => ['Giao việc nội bộ', 'assignment', <<<'MAIL'
Chào {{nguoi_nhan}},

Nhờ {{nguoi_nhan}} nhận ticket {{ticket_code}} — {{domain}} — {{priority}}.

{{tom_tat_noi_bo}}
Kết quả cần bàn giao là {{tieu_chi_dat}}. Hạn nhận việc {{han_nhan}}. Mốc cập nhật tiếp theo {{hen_cap_nhat}}.

Mở {{lien_ket_noi_bo}} để nhận việc hoặc trả lại kèm lý do. Đầu mối Support là {{support_owner}}.
MAIL],
    'M08' => ['Nhờ hosting hoặc IT kiểm tra', 'partner', <<<'MAIL'
Dear anh/chị,

Team ghi nhận {{hien_tuong}} trên {{domain}} vào {{thoi_diem_va_mui_gio}}. Team đã kiểm tra {{da_thu}} và ghi nhận {{ket_qua}}.

Nhờ anh/chị đối chiếu {{nhat_ky_hoac_cau_hinh}} trong khoảng thời gian trên và phản hồi giúp Team mã yêu cầu, kết quả kiểm tra cùng thời gian dự kiến cập nhật tiếp theo.

Cảm ơn anh/chị.
MAIL],
];
