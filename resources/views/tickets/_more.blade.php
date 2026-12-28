@if($ticket->error_url)<x-f col="col-md-8" name="error_url" label="Link xem lỗi" type="url" :value="$ticket->error_url" placeholder="https://" />@endif
<x-f col="col-md-4" name="effort" label="Số giờ làm / Manday" :value="$ticket->effort" />
<x-f col="col-12" name="report_note" label="Ghi chú ngắn khi gửi dev" :value="$ticket->report_note" maxlength="150" hint="Hiện trong ngoặc ở cuối dòng tin gửi dev, ví dụ: Đợi cấu hình HTTPS." />
<x-f col="col-md-6" name="support_note" label="Support note" type="textarea" rows="4" :value="$ticket->support_note" data-no-draft="1" hint="Dev thấy phần này." />
<x-f col="col-md-6" name="dev_note" label="Kỹ thuật note" type="textarea" rows="4" :value="$ticket->dev_note" hint="Dev thấy phần này." />
