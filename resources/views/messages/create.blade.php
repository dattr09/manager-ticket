<x-layout title="Soạn thư">
    @php($clean = $ticket->attachments->where('scan_state', 'clean'))
    <script type="application/json" id="template-data">{!! json_encode($templates, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <a href="{{ route('tickets.show', $ticket) }}">Quay lại {{ $ticket->code }}</a>
    <div class="page-head mt-2"><h1>Soạn thư gửi ra ngoài</h1><span class="text-secondary">{{ $ticket->customer->name }} · {{ $ticket->website->domain }}</span></div>
    <div class="row g-3"><div class="col-lg-8">
    <form id="mail-form" method="post" action="{{ route('messages.preview', $ticket) }}" data-ajax data-draft="{{ $ticket->code }}:mail:{{ $draft?->id ?? 'new' }}" class="sheet"><div class="in row g-3">@csrf
        @if($draft)<input type="hidden" name="draft_id" value="{{ $draft->id }}">@endif
        <x-f col="col-md-6" name="kind" label="Loại thư" type="select" required :value="$draft?->kind ?? $kind" :options="config('ticketing.outbound_kinds')" hint="Chỉ thư “Kết quả xử lý” chuyển ticket sang chờ khách xác nhận." />
        <div class="col-md-6"><label class="form-label" for="template">Mẫu thư</label><select class="form-select" id="template"><option value="">Tự soạn</option>@foreach($templates as $t)<option value="{{ $t['code'] }}">{{ $t['code'] }} · {{ $t['name'] }}</option>@endforeach</select></div>
        <x-f col="col-md-6" name="to" label="Người nhận" required :value="$draft ? implode(', ', $draft->to ?? []) : ($ticket->sender_email ?? $ticket->contact?->email)" list="contacts" /><x-f col="col-md-6" name="cc" label="CC" :value="implode(', ', $draft?->cc ?? [])" list="contacts" />
        <datalist id="contacts">@foreach($ticket->customer->contacts->where('is_active', true) as $c)<option value="{{ $c->email }}">{{ $c->name }}{{ $c->is_partner ? ' (đối tác)' : '' }}</option>@endforeach</datalist>
        <x-f col="col-md-8" name="subject" label="Tiêu đề" required :value="$draft?->subject ?? $subject" />
        <x-f col="col-md-4" name="reply_to_id" label="Luồng thư" type="select" :value="$draft ? ($draft->in_reply_to ? $replyTo?->id : '') : $replyTo?->id" empty="Thư mới" :options="$replyTo ? [$replyTo->id => 'Trả lời: '.\Illuminate\Support\Str::limit($replyTo->subject, 40)] : []" />
        <div class="col-12"><x-f name="body" label="Nội dung" type="textarea" rows="16" required :value="$draft?->body" /><div class="late small" id="unfilled" aria-live="polite"></div></div>
        <fieldset class="col-12"><legend class="form-label fs-6">Tệp gửi kèm</legend>
            @forelse($clean->whereIn('scope', ['customer', 'partner']) as $f)<div class="form-check"><input class="form-check-input" type="checkbox" name="attachment_ids[]" value="{{ $f->id }}" id="att{{ $f->id }}" @checked($draft?->attachments->contains('id', $f->id))><label class="form-check-label" for="att{{ $f->id }}">{{ $f->original_name }} · {{ $f->scope === 'customer' ? 'gửi khách' : 'gửi đối tác' }}</label></div>
            @empty<p class="text-secondary mb-0">Chưa có tệp nào được duyệt gửi ra ngoài. Đổi phạm vi trong tab Tệp của ticket.</p>@endforelse</fieldset>
        <x-f col="col-12" name="extra_codes" label="Thư này cũng áp dụng cho mã khác" :value="$extraCodes" hint="Chỉ mã cùng khách. Với thư kết quả, từng mã phải đang chờ Support phản hồi." />
        <div class="col-12"><button class="btn btn-primary">Xem trước</button></div>
    </div></form></div>
    <div class="col-lg-4"><section class="sheet"><header><h2>Hạng mục</h2></header><div class="rows">@foreach($ticket->items as $i)<div class="wrap">{{ $i->position }}. {{ $i->title }}<div class="text-secondary small">{{ label('item_statuses', $i->status) }}{{ $i->client_result ? " · {$i->client_result}" : '' }}</div></div>@endforeach</div></section></div></div>
</x-layout>
