<?php

// Thư viện tình huống (mục 9 của đặc tả): mã => [tên, nhóm gợi ý, biểu mẫu bổ sung, các bước, bằng chứng nghiệm thu]
return [
    'W01' => ['Đổi domain, trang chủ chạy, trang con 404', 'WP_LARAVEL', 'bug', [
        'Ghi URL mẫu, tình trạng WP Admin, máy chủ thật, domain mapping, document root, rewrite và cache',
        'Nếu WP Admin không vào được, phối hợp hosting kiểm tra cấu hình theo đúng máy chủ',
    ], 'URL con có nội dung đúng, đăng nhập theo quyền hoạt động, URL sai vẫn 404, không vòng lặp'],
    'W02' => ['Nâng WordPress, PHP, theme, plugin', 'WP_LARAVEL', 'general', [
        'Chụp danh sách phiên bản và trạng thái bật/tắt, kiểm tra ACF PRO, WPML, plugin trả phí và tùy biến',
        'Sao lưu, thử từng nhóm trên staging và ghi lỗi phát sinh',
    ], 'Bảng trước/sau, kiểm tra quản trị, lưu nội dung, upload, form, tìm kiếm và checkout nếu có. Ghi mục cần hoãn'],
    'W03' => ['WordPress, ACF, WPML, Polylang', 'WP_LARAVEL', 'bug', [
        'Xác định trường, loại bài, template, menu, chuỗi dịch và ngôn ngữ mặc định',
        'Ghi phần khách chỉnh được trong CMS',
    ], 'Nội dung, slug, bộ lọc, liên kết và menu đúng theo từng ngôn ngữ. Không ghi đè bản dịch khác'],
    'W04' => ['WooCommerce, sản phẩm và giỏ hàng', 'WP_LARAVEL', 'bug', [
        'Kiểm tra sản phẩm đơn/biến thể, giá, tồn, bộ lọc, mã giảm giá, quà tặng, địa chỉ và điều kiện mua',
        'Xác nhận quy tắc sản phẩm chỉ báo giá',
    ], 'Ma trận dữ liệu thử có giá, không giá, biến thể, mobile/desktop. Đúng nút tư vấn, giỏ, phí và điều kiện đặt hàng đã duyệt'],
    'W05' => ['9Pay, Nhanh.vn, SPX, Meta', 'WP_LARAVEL', 'bug', [
        'Thu mã đơn đã che dữ liệu, mốc giờ, trạng thái ở từng hệ thống và log đồng bộ',
        'Phân biệt đã thanh toán, đã tạo đơn và đã đồng bộ vận chuyển',
    ], 'Đối chiếu từng bên, thử tình huống callback lặp hoặc đến trễ trong môi trường thử. Không thu tiền, tạo vận đơn hay trừ tồn hai lần'],
    'W06' => ['Laravel hoặc Botble', 'WP_LARAVEL', 'bug', [
        'Ghi module, plugin, theme, đường dẫn, môi trường, thay đổi gần nhất và lỗi ứng dụng',
        'Xác định phạm vi tùy biến và cách triển khai',
    ], 'Chức năng mục tiêu và phân quyền đúng sau triển khai. Có phiên bản phát hành và cách quay lại'],
    'N01' => ['FE .NET và đa ngôn ngữ', 'DOTNET_FE', 'bug', [
        'Chỉ rõ template, vùng hiển thị, MasterPage, CSS/JS, nhãn form, ngày tháng và breadcrumb từng ngôn ngữ',
    ], 'Đối chiếu EN, DE, PL hoặc ngôn ngữ thực tế ở trang danh sách, chi tiết và mobile. Nút reset, thông báo và điều hướng đúng'],
    'N02' => ['BE .NET và IIS', 'DOTNET_BE', 'bug', [
        'Ghi URL, quy tắc IIS, tham số, trang .aspx, nội dung CMS, xử lý phía máy chủ hoặc DLL',
        'Xác minh đúng quyền RDP và bản build',
    ], 'Kiểm tra mã HTTP, URL đích, gửi form, dữ liệu và phân trang thật. Có bản cấu hình hoặc bản phát hành để hoàn tác'],
    'D01' => ['Giao diện, popup, hình ảnh', 'DESIGN', 'ui', [
        'Lưu mẫu Figma hoặc ảnh có đánh dấu vị trí, kích thước, điểm gãy, trang áp dụng, điều kiện bật popup và phần giữ nguyên',
    ], 'Ảnh trước/sau cùng chiều rộng, thử desktop và mobile, kiểm tra nhấp nút, cuộn, đóng popup, tần suất hiện và ngôn ngữ'],
    'H01' => ['Di dời, DNS, SSL, go-live', 'INFRA', 'general', [
        'Xác nhận chủ thể quản lý, domain chính, nơi mới, bản ghi web và mail, hạn host cũ, thời điểm hạn chế sửa nội dung',
        'Sao lưu, khôi phục thử, kiểm tra bằng preview trước cắt chuyển',
    ], 'Trang chủ và trang con, HTTPS, đăng nhập, ảnh, form, đơn thử và mail đúng. Gỡ cấu hình kiểm tra cục bộ rồi xác minh lại. Ghi thời điểm mở cập nhật'],
    'H02' => ['Lỗi 500/503, chậm hoặc đầy dung lượng', 'INFRA', 'bug', [
        'Ghi mốc lỗi, đường dẫn, mức ảnh hưởng, thay đổi gần nhất, dữ liệu tài nguyên và log đã che thông tin',
        'Đối chiếu ứng dụng và hosting',
    ], 'Có kết quả trước/sau trên cùng tác vụ, thời gian theo dõi và người phụ trách nếu sự cố lặp lại'],
    'H03' => ['FTP, hosting, RDP, database, restore', 'INFRA', 'general', [
        'Xác minh đúng site và máy chủ, quyền được cấp, bản sao, phiên bản và thời điểm dữ liệu',
        'Kiểm tra khả năng phục hồi ở môi trường tách biệt',
    ], 'Mở được đúng chức năng theo quyền. Đối chiếu dữ liệu mẫu, tệp, media và thông tin sẽ bị ảnh hưởng trước khi thay dữ liệu thật'],
    'H04' => ['Dấu hiệu bất thường hoặc spam', 'INFRA', 'bug', [
        'Giới hạn người xem, lưu bằng chứng, báo đầu mối bảo mật, phối hợp cô lập và phục hồi theo quy trình được duyệt',
    ], 'Ghi phần đã kiểm chứng, việc thu hồi quyền tạm, kết quả xác minh sau khôi phục, người theo dõi và mốc rà soát'],
    'F01' => ['CF7, SMTP, reCAPTCHA', 'WP_LARAVEL', 'bug', [
        'Ghi form, ngôn ngữ, mail tag, trường ẩn như SKU, tệp, người nhận thử',
        'Kiểm tra gửi biểu mẫu, kết nối mail, xác thực, hạn mức, thư rác',
    ], 'Thử dữ liệu hợp lệ và không hợp lệ. Xác minh thư thực nhận và đủ trường, kể cả khi SMTP test trước đó báo thành công'],
    'S01' => ['SEO, GSC, 301, sitemap', 'SUPPORT', 'bug', [
        'Lưu URL nguồn/đích, trạng thái HTTP, canonical, robots, hreflang, H1, sitemap, schema và ngôn ngữ',
        'Phân biệt tham số thừa với phân trang có giá trị',
    ], 'Bảng URL trước/sau, đích hợp lệ và không vòng lặp. Kiểm tra URL đối chứng cần giữ nguyên. Tách kết quả kỹ thuật khỏi thời gian Google cập nhật'],
    'S02' => ['Favicon, Open Graph, Zalo, Facebook', 'SUPPORT', 'bug', [
        'Xác minh HTML được trả về, URL ảnh, HTTPS, cache, phản hồi khi chia sẻ và log chặn nếu có',
        'Lưu thời điểm và ảnh xem trước',
    ], 'Tài nguyên đúng, truy cập được, có kết quả thử từng kênh. Nếu nền tảng còn giữ cache, ghi rõ giới hạn và ngày kiểm tra tiếp'],
    'S03' => ['GA4, GTM, Pixel, consent', 'SUPPORT', 'bug', [
        'Xác minh đúng tài khoản website, vị trí chèn, sự kiện và điều kiện đồng ý',
        'Kiểm tra bản đồ hoặc script trước/sau lựa chọn',
    ], 'Sự kiện thử đúng số lần trên đúng thuộc tính, điều kiện đồng ý hoạt động, ảnh đối chiếu đã ẩn định danh cần bảo vệ'],
    'S04' => ['Hiệu năng và hình ảnh', 'SUPPORT', 'bug', [
        'Chọn URL, thiết bị, mạng, trạng thái cache',
        'Đo ảnh đầu trang, ảnh nặng, font, JS, LCP, CLS, INP nếu có dữ liệu',
    ], 'So sánh trước/sau cùng điều kiện, tổng dung lượng và chức năng còn hoạt động. Ghi rõ dữ liệu đo thử hay người dùng thực'],
    'S05' => ['Tra cứu nền tảng và bên triển khai', 'SUPPORT', 'general', [
        'Ghi ngày kiểm tra, nguồn công khai, thông tin khách xác nhận',
        'Tách CMS, đơn vị phát triển, đơn vị bảo trì và hosting',
    ], 'Mỗi nhận định có nguồn và độ chắc chắn. Chưa đủ dữ liệu thì để chưa xác định'],
    'B01' => ['Hướng dẫn và nhập nội dung', 'SUPPORT', 'general', [
        'Ghi tài khoản cần quyền gì, màn hình CMS, trường, tệp mẫu, số dòng, quy tắc dữ liệu trống và thao tác khách tự làm',
    ], 'Có ảnh hoặc video, đường dẫn thao tác, dữ liệu mẫu và số dòng thành công, lỗi, bỏ qua'],
    'B02' => ['Hết bảo hành, gia hạn, báo giá', 'PM_TECH', 'paid', [
        'Đối chiếu từng dịch vụ và thời hạn',
        'Tách chi phí hosting, bảo trì và nâng cấp',
        'Ghi các phương án, hạng mục được chọn, phiên bản khách duyệt',
    ], 'Có bằng chứng quyết định, người phụ trách và ngày hiệu lực. Không tự gia hạn hoặc cam kết giá khi chưa xác nhận'],
    'B03' => ['Bàn giao hoặc ngừng website', 'PM_TECH', 'general', [
        'Xác minh thẩm quyền, domain, thời điểm, nơi nhận, ảnh hưởng email, bản sao source, database và tài liệu',
        'Chốt cách khôi phục khi cần',
    ], 'Danh sách theo từng website, bằng chứng bàn giao và hạn liên kết. Chỉ ngừng dịch vụ khi đã xác nhận đúng phạm vi và thời điểm'],
];
