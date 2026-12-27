<?php

return [
    'timezone' => env('TICKET_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'code_prefix' => env('TICKET_CODE_PREFIX', 'CC'),
    'brand' => 'Cánh Cam',
    // Mật khẩu các tài khoản mẫu do DemoSeeder tạo. Để trống thì dùng mật khẩu ghi trong README.
    'demo_password' => env('DEMO_PASSWORD'),

    // Vai trò phải bật xác thực hai lớp trước khi dùng (tách bằng dấu phẩy, để trống là không bắt buộc).
    'mfa_required_roles' => array_values(array_filter(array_map('trim', explode(',', (string) env('TICKET_MFA_REQUIRED_ROLES', 'admin'))))),

    'mail' => [
        // Dừng mọi thư đi. Bật khi phục hồi bản sao hoặc diễn tập.
        'paused' => (bool) env('TICKET_OUTBOUND_PAUSED', false),
        // Ngoài production chỉ gửi thật tới các địa chỉ hoặc @tên-miền này.
        'allowed_recipients' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('TICKET_MAIL_ALLOWED_RECIPIENTS', '')))))),
        'max_attempts' => 5,
        'retry_minutes' => [1, 5, 15, 60],
        'stuck_minutes' => 5,
        'max_total_attachment_bytes' => 20 * 1024 * 1024,
    ],

    'attachments' => [
        'max_files' => 5,
        'max_kb' => 10 * 1024,
        // signature: chỉ kiểm tra định dạng. clamav: thêm quét mã độc, tệp bị giữ tới khi quét xong.
        'scanner' => env('TICKET_ATTACHMENT_SCANNER', 'signature'),
        'clamav_binary' => env('TICKET_CLAMAV_BINARY', 'clamdscan'),
        'types' => [
            'png' => ['image/png'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
            'txt' => ['text/plain'],
        ],
    ],

    'reminders' => [
        'sla_thresholds' => [75, 90, 100],
        'long_timer_hours' => 8,
        'service_expiry_days' => 30,
        'accept_minutes' => 60,
    ],

    'roles' => [
        'admin' => 'Quản trị hệ thống',
        'support' => 'Support',
        'lead' => 'Trưởng nhóm / PM',
        'handler' => 'Người xử lý',
        'tester' => 'Người kiểm thử',
        'reporter' => 'Người xem báo cáo',
    ],

    'permissions' => [
        'inbox.manage' => 'Ghi nhận và phân loại thư đến',
        'tickets.view' => 'Xem ticket trong phạm vi',
        'tickets.create' => 'Tạo ticket',
        'tickets.edit' => 'Sửa thông tin, hạng mục, hạn, ưu tiên',
        'tickets.assign' => 'Giao việc, chuyển nhóm',
        'tickets.handle' => 'Nhận và xử lý việc được giao',
        'tickets.test' => 'Kiểm thử hạng mục được giao',
        'tickets.note' => 'Ghi chú và tải tệp',
        'tickets.reply' => 'Gửi thư khách và đối tác',
        'tickets.close' => 'Đóng và mở lại',
        'tickets.cancel' => 'Hủy và ghi trùng',
        'worklogs.write' => 'Ghi giờ công',
        'worklogs.approve' => 'Duyệt giờ tính phí',
        'approvals.record' => 'Lập phiếu và ghi quyết định của khách',
        'approvals.decide' => 'Duyệt nội bộ',
        'directory.view' => 'Xem khách hàng và website',
        'directory.manage' => 'Sửa khách hàng và website',
        'reports.view' => 'Xem báo cáo',
        'reports.export' => 'Xuất bảng nội bộ',
        'reports.client' => 'Xuất bản gửi khách',
        'admin.users' => 'Quản lý tài khoản, nhóm, quyền',
        'admin.settings' => 'Cấu hình SLA, lịch, danh mục, mẫu',
        'admin.audit' => 'Xem nhật ký quản trị',
    ],

    'default_role_permissions' => [
        'admin' => ['admin.users', 'admin.settings', 'admin.audit'],
        'support' => ['inbox.manage', 'tickets.view', 'tickets.create', 'tickets.edit', 'tickets.assign', 'tickets.test', 'tickets.note', 'tickets.reply', 'tickets.close', 'tickets.cancel', 'worklogs.write', 'approvals.record', 'directory.view', 'directory.manage', 'reports.view', 'reports.export', 'reports.client'],
        'lead' => ['tickets.view', 'tickets.create', 'tickets.edit', 'tickets.assign', 'tickets.handle', 'tickets.test', 'tickets.note', 'tickets.cancel', 'worklogs.write', 'worklogs.approve', 'approvals.record', 'approvals.decide', 'directory.view', 'reports.view', 'reports.export'],
        'handler' => ['tickets.view', 'tickets.handle', 'tickets.test', 'tickets.note', 'worklogs.write'],
        'tester' => ['tickets.view', 'tickets.test', 'tickets.note', 'worklogs.write'],
        'reporter' => ['reports.view', 'reports.export'],
    ],

    'teams' => [
        'PM_TECH' => ['PM – Kỹ thuật', 'Chưa rõ phạm vi, ước lượng, báo giá, thay đổi lớn, cần điều phối'],
        'INFRA' => ['Server – Domain', 'Domain, DNS, hosting, SSL, CDN, WAF, di dời, RDP, sự cố máy chủ'],
        'WP_LARAVEL' => ['WordPress – Laravel', 'WordPress, WooCommerce, PHP, plugin, theme, ACF, WPML, Laravel, Botble'],
        'DOTNET_FE' => ['FE .NET', 'Giao diện, CSS, JavaScript, hiển thị theo ngôn ngữ, template phần nhìn'],
        'DOTNET_BE' => ['BE .NET', 'Xử lý form, dữ liệu, API, WebForms, logic CMS, build và DLL'],
        'SUPPORT' => ['Support', 'Tiếp nhận, hướng dẫn CMS, xác minh, cấu hình trong quyền, kiểm thử, phản hồi'],
        'DESIGN' => ['Design', 'Banner, logo, favicon, thumbnail chia sẻ, bố cục cần duyệt'],
    ],

    'environments' => ['production' => 'Production', 'staging' => 'Staging', 'unknown' => 'Chưa xác định'],
    'sources' => ['email' => 'Email', 'phone' => 'Điện thoại', 'chat' => 'Chat', 'internal' => 'Nội bộ', 'legacy' => 'Nhập việc tồn'],
    'scope_statuses' => ['unknown' => 'Chưa xác minh', 'warranty' => 'Bảo hành', 'maintenance' => 'Bảo trì', 'extra' => 'Phát sinh', 'internal' => 'Nội bộ'],
    'impacts' => ['site' => 'Toàn website hoặc quy trình chính của nhiều người', 'feature' => 'Một chức năng, nhóm khách hoặc ngôn ngữ', 'minor' => 'Lỗi nhỏ, một nội dung hoặc tư vấn'],
    'urgencies' => ['now' => 'Cần ngay, chưa có cách dùng tạm', 'workaround' => 'Ảnh hưởng rõ, có cách dùng tạm', 'schedulable' => 'Có thể lên lịch'],
    'priority_matrix' => [
        'site' => ['now' => 'P1', 'workaround' => 'P2', 'schedulable' => 'P2'],
        'feature' => ['now' => 'P2', 'workaround' => 'P2', 'schedulable' => 'P3'],
        'minor' => ['now' => 'P3', 'workaround' => 'P3', 'schedulable' => 'P4'],
    ],
    'priorities' => ['P1' => 'P1 · Nghiêm trọng', 'P2' => 'P2 · Cao', 'P3' => 'P3 · Thông thường', 'P4' => 'P4 · Có kế hoạch'],

    'waiting_reasons' => ['CUSTOMER' => 'Chờ khách', 'ACCESS' => 'Chờ quyền', 'VENDOR' => 'Chờ đối tác', 'APPROVAL' => 'Chờ duyệt', 'WINDOW' => 'Chờ lịch triển khai'],
    'close_reasons' => ['customer_confirmed' => 'Khách đã xác nhận', 'approved_exception' => 'Theo phiếu duyệt đóng'],
    'cancel_reasons' => ['duplicate' => 'Trùng yêu cầu', 'withdrawn' => 'Khách rút yêu cầu', 'invalid' => 'Không thuộc phạm vi hỗ trợ', 'other' => 'Lý do khác'],

    'item_statuses' => ['todo' => 'Chưa làm', 'doing' => 'Đang làm', 'waiting' => 'Đang chờ', 'testing' => 'Chờ kiểm', 'passed' => 'Đạt', 'failed' => 'Chưa đạt', 'withdrawn' => 'Đã rút'],
    // Cách diễn đạt cho bản gửi khách.
    'item_statuses_client' => ['todo' => 'Đã tiếp nhận', 'doing' => 'Đang thực hiện', 'waiting' => 'Đang chờ thông tin', 'testing' => 'Đang kiểm tra', 'passed' => 'Đã hoàn tất kiểm tra', 'failed' => 'Đang thực hiện', 'withdrawn' => 'Không triển khai đợt này'],

    'work_kinds' => ['analysis' => 'Phân tích', 'fix' => 'Sửa', 'test' => 'Kiểm thử', 'deploy' => 'Triển khai', 'communication' => 'Trao đổi'],
    'approval_kinds' => ['cost' => 'Báo giá phát sinh', 'scope' => 'Phạm vi', 'production' => 'Thay đổi production', 'exception' => 'Ngoại lệ', 'closing' => 'Đóng không có xác nhận'],
    'relation_types' => ['related' => 'Liên quan', 'blocks' => 'Phải xong trước', 'duplicate_of' => 'Trùng với'],
    'service_kinds' => ['warranty' => 'Bảo hành', 'maintenance' => 'Bảo trì', 'hosting' => 'Hosting', 'domain' => 'Domain', 'ssl' => 'SSL', 'other' => 'Khác'],
    'access_kinds' => ['CMS' => 'CMS', 'FTP' => 'FTP/SFTP', 'HOSTING' => 'Hosting', 'RDP' => 'RDP/SSH', 'DNS' => 'Domain/DNS'],
    'platforms' => ['WordPress', 'WooCommerce', 'Laravel', 'Botble', '.NET', 'Khác'],

    'outbound_kinds' => ['ack' => 'Xác nhận tiếp nhận', 'info_request' => 'Xin thông tin', 'migration' => 'Phối hợp di dời', 'progress' => 'Cập nhật tiến độ', 'quote' => 'Báo giá phát sinh', 'result' => 'Kết quả xử lý', 'partner' => 'Thư đối tác', 'other' => 'Thư khác'],
    'inbound_purposes' => ['original' => 'Yêu cầu gốc', 'supplement' => 'Bổ sung thông tin', 'recurrence' => 'Báo lỗi còn hoặc tái diễn', 'confirmation' => 'Khách xác nhận kết quả', 'thanks' => 'Thư cảm ơn', 'auto' => 'Thư tự động', 'partner' => 'Đối tác trả lời'],
    'message_states' => ['unprocessed' => 'Chưa xử lý', 'needs_review' => 'Cần xác minh', 'linked' => 'Đã liên kết', 'ignored' => 'Đã bỏ qua', 'draft' => 'Nháp', 'queued' => 'Chờ gửi', 'sending' => 'Đang gửi', 'sent' => 'Đã gửi', 'failed' => 'Gửi lỗi', 'unknown' => 'Chưa rõ kết quả', 'bounced' => 'Bị trả lại', 'cancelled' => 'Đã hủy'],
    'sla_types' => ['first_response' => 'Phản hồi đầu', 'resolution' => 'Xử lý', 'eta' => 'Báo phương án'],

    'detail_forms' => [
        'general' => [],
        'bug' => ['url' => 'URL hoặc chức năng', 'since' => 'Xuất hiện từ khi nào', 'steps' => 'Thao tác tái hiện', 'actual' => 'Kết quả thực tế', 'expected' => 'Kết quả mong muốn', 'logged_in' => 'Có đăng nhập hay không', 'last_change' => 'Thay đổi gần nhất'],
        'ui' => ['page' => 'Trang và vị trí', 'desired' => 'Mẫu mong muốn', 'devices' => 'Thiết bị, kích thước', 'language' => 'Ngôn ngữ', 'keep' => 'Phần phải giữ nguyên'],
        'paid' => ['scope_basis' => 'Căn cứ phạm vi', 'estimate' => 'Ước lượng', 'decision_maker' => 'Người có quyền quyết định'],
    ],

    'description_template' => "Yêu cầu của khách: \nWebsite, môi trường: \nHiện trạng: \nCách tái hiện: \nKết quả mong đợi: \nẢnh hưởng: \nĐã kiểm tra: \nCòn thiếu: \nGiới hạn thay đổi: ",
];
