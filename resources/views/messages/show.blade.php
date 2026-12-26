<x-layout title="Thư gửi đi">
    @php($draft = $message->state === 'draft')
    <a href="{{ route('tickets.show', $ticket) }}">Quay lại {{ $ticket->code }}</a>
    <div class="page-head mt-2"><h1>{{ $draft ? 'Kiểm tra trước khi gửi' : 'Thư đã soạn' }}</h1><span class="st {{ in_array($message->state, ['failed', 'unknown', 'bounced']) ? 'st-bad' : '' }}">{{ label('message_states', $message->state) }}</span></div>
    <div class="row g-3"><div class="col-lg-7">
        <section class="mailbox"><dl class="facts"><dt>Người nhận</dt><dd><strong>{{ implode(', ', $message->to ?? []) }}</strong></dd><dt>CC</dt><dd>{{ implode(', ', $message->cc ?? []) ?: '—' }}</dd><dt>Tiêu đề</dt><dd>{{ $message->subject }}</dd><dt>Loại</dt><dd>{{ $message->kind === 'assignment' ? 'Giao việc nội bộ' : label('outbound_kinds', $message->kind) }}</dd>
            <dt>Tệp</dt><dd>{{ $message->attachments->pluck('original_name')->join(', ') ?: 'Không có' }}</dd>@if($message->tickets->count() > 1)<dt>Áp dụng cho</dt><dd>{{ $message->tickets->pluck('code')->join(', ') }}</dd>@endif @if($message->sent_at)<dt>Gửi lúc</dt><dd class="num">{{ vn($message->sent_at) }}</dd><dt>Bằng chứng</dt><dd>{{ $message->delivery_evidence }}</dd>@endif</dl><hr><div class="prose">{{ $message->body }}</div></section>
    </div><div class="col-lg-5 stack">
    @if($draft)
        @if($review['errors'])<div class="alert alert-danger mb-0"><strong>Chưa gửi được:</strong><ul class="mb-0">@foreach($review['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        @if($review['warnings'])<div class="alert alert-warning mb-0"><strong>Cần kiểm tra người nhận:</strong><ul class="mb-0">@foreach($review['warnings'] as $w)<li>{{ $w }}</li>@endforeach</ul></div>@endif
        <section class="sheet"><form class="in d-grid gap-3" method="post" action="{{ route('messages.send', $ticket) }}" data-ajax>@csrf<input type="hidden" name="_idem" value="send-{{ $message->id }}-{{ substr($stamp, 0, 12) }}"><input type="hidden" name="message_id" value="{{ $message->id }}"><input type="hidden" name="draft_stamp" value="{{ $stamp }}">
            <x-f name="confirmed" label="Tôi đã kiểm tra người nhận, nội dung và tệp" type="checkbox" required />
            @if($review['warnings'])<x-f name="accept_warnings" label="Tôi xác nhận các địa chỉ được cảnh báo là đúng" type="checkbox" required />@endif
            <x-f name="external" label="Tôi đã gửi thư này từ hộp thư, chỉ ghi nhận" type="checkbox" />
            <div class="d-grid gap-3" data-show="external=1"><x-f name="sent_at" label="Giờ gửi" type="datetime-local" required :value="vn_input(now())" /><x-f name="evidence" label="Bằng chứng" required placeholder="Liên kết hoặc mã thư trong hộp thư đã gửi" /></div>
            <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" @disabled($review['errors'])>Xác nhận gửi</button><a class="btn btn-outline-secondary" href="{{ route('messages.create', [$ticket, 'draft' => $message->id]) }}">Sửa tiếp</a></div></form></section>
    @elseif(auth()->user()->allows('tickets.reply'))
        @if($message->last_error)<div class="alert alert-danger mb-0">{{ $message->last_error }}</div>@endif
        @php($ops = ['failed' => ['retry' => 'Gửi lại', 'redraft' => 'Sửa người nhận hoặc nội dung', 'confirm_sent' => 'Thư thực ra đã gửi', 'cancel' => 'Hủy thư'], 'unknown' => ['confirm_sent' => 'Đã đối chiếu: thư đã gửi', 'retry' => 'Đã đối chiếu: thư chưa gửi, gửi lại', 'bounced' => 'Thư bị trả lại'], 'sent' => ['bounced' => 'Thư bị trả lại'], 'queued' => ['cancel' => 'Hủy thư'], 'bounced' => ['redraft' => 'Soạn lại để gửi']][$message->state] ?? [])
        @if($message->kind === 'assignment')@php($ops = array_diff_key($ops, ['redraft' => 1]))@endif
        @if($ops)<section class="sheet"><header><h2>Xử lý thư</h2></header><form class="in d-grid gap-3" method="post" action="{{ route('messages.manage', [$ticket, $message]) }}" data-ajax>@csrf
            @if($message->state === 'unknown')<p class="mb-0">Kết nối bị ngắt trong lúc gửi. Hãy tìm mã thư <code class="wrap">{{ $message->message_id }}</code> trong hộp thư đã gửi hoặc hỏi người nhận trước khi chọn.</p>@endif
            <x-f name="operation" label="Kết quả đối chiếu" type="select" required :options="$ops" /><div data-show="operation=confirm_sent"><x-f name="sent_at" label="Giờ gửi thực tế" type="datetime-local" required :value="vn_input(now())" /></div><x-f name="evidence" label="Bằng chứng hoặc lý do" hint="Có thể để trống khi gửi lại thư lỗi hoặc soạn lại." /><div><button class="btn btn-primary">Lưu</button></div></form></section>@endif
    @endif
    @if($attempts->isNotEmpty())<section class="sheet"><header><h2>Các lần gửi</h2></header><div class="rows">@foreach($attempts as $a)<div class="wrap"><strong>Lần {{ $a->attempt_no }}</strong>: {{ ['accepted' => 'Đã chấp nhận', 'retry' => 'Lỗi tạm, sẽ thử lại', 'failed' => 'Lỗi', 'unknown' => 'Chưa rõ', 'cancelled' => 'Đã hủy'][$a->result] }} {{ $a->response_code }}<div class="text-secondary small">{{ vn($a->started_at, 'H:i:s d/m') }} {{ $a->error }}</div></div>@endforeach</div></section>@endif
    </div></div>
</x-layout>
