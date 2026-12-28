<?php

return [
    'timezone' => env('TICKET_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    // Mật khẩu các tài khoản mẫu do DemoSeeder tạo. Để trống thì dùng mật khẩu ghi trong README.
    'demo_password' => env('DEMO_PASSWORD'),
    // false: tắt hẳn xác thực hai lớp, kể cả với tài khoản từng bật. true: Support tự bật ở trang Tài khoản và bảo mật.
    'mfa' => (bool) env('TICKET_MFA', false),
    // Chỉ có tác dụng khi mfa là true. true: mọi tài khoản Support phải bật trước khi dùng.
    'mfa_required' => (bool) env('TICKET_MFA_REQUIRED', false),

    // false: bỏ qua danh sách IP được phép trong trang Cài đặt. Dùng khi lỡ khóa hết mọi người.
    'ip_check' => (bool) env('TICKET_IP_CHECK', true),

    'mail' => [
        // Dừng thư nhắc hạn. Bật khi phục hồi bản sao hoặc diễn tập.
        'paused' => (bool) env('TICKET_OUTBOUND_PAUSED', false),
    ],

    // Số ý ghi được trong một lần thêm yêu cầu.
    'max_items' => 20,

    'attachments' => [
        // Dọn ảnh chỉ xóa ảnh tải lên quá số ngày này, của yêu cầu đã phản hồi khách hoặc đã hủy.
        'image_days' => 10,
        // Số ngày giữa hai lần dọn tự động, tính lại từ lần dọn gần nhất kể cả dọn tay.
        'image_cycle_days' => 30,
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

    'sources' => ['zalo' => 'Zalo', 'email' => 'Email', 'phone' => 'Điện thoại', 'other' => 'Khác'],

    'statuses' => ['new' => 'Mới', 'sent' => 'Đã gửi dev', 'doing' => 'Đang làm', 'waiting' => 'Đang chờ', 'dev_done' => 'Dev đã xong', 'done' => 'Đã phản hồi khách', 'cancelled' => 'Đã hủy'],
    // Màu nhãn trong app.css.
    'status_tones' => ['new' => 'new', 'sent' => 'active', 'doing' => 'active', 'waiting' => 'wait', 'dev_done' => 'check', 'done' => 'done', 'cancelled' => 'off'],
    'open_statuses' => ['new', 'sent', 'doing', 'waiting', 'dev_done'],
    // Việc còn nằm bên dev, đưa vào tin tổng hợp.
    'report_statuses' => ['new', 'sent', 'doing', 'waiting'],

    'renewal_kinds' => ['maintenance' => 'Bảo trì', 'hosting' => 'Hosting', 'domain' => 'Domain', 'ssl' => 'SSL'],
    'renewal_cycles' => [1 => 'Mỗi tháng', 3 => 'Mỗi 3 tháng', 6 => 'Mỗi 6 tháng', 12 => 'Mỗi năm', 24 => 'Mỗi 2 năm', 36 => 'Mỗi 3 năm'],
    // Ngoài mốc "nhắc trước" của từng hạn, thư còn nhắc lại ở các mốc này (số ngày còn lại).
    'renewal_milestones' => [14, 7, 3, 1, 0],
];
