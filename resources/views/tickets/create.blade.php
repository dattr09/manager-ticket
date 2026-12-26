<x-layout title="Tạo ticket">
    <?php
    $siteData = $websites->mapWithKeys(fn ($w) => [$w->id => [
        'customer_id' => $w->customer_id, 'customer' => $w->customer->name, 'team' => $w->default_team_id,
        'contacts' => $w->customer->contacts->where('is_active', true)->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'email' => strtolower($c->email),
            'label' => trim(($c->name ?? '').' · '.$c->email, ' ·').($c->verified_at ? '' : ' (chưa xác minh)'),
        ])->values(),
        'services' => $w->services->where('is_active', true)->map(fn ($s) => [
            'id' => $s->id,
            'label' => label('service_kinds', $s->kind).($s->contract_ref ? " · {$s->contract_ref}" : '').($s->ends_on ? ' · đến '.$s->ends_on->format('d/m/Y') : ''),
        ])->values(),
    ]]);
    ?>
    <script type="application/json" id="site-data">{!! json_encode($siteData, JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <div class="page-head"><h1>Tạo ticket</h1>@if($message)<a href="{{ route('inbox.show', $message) }}">Từ thư “{{ \Illuminate\Support\Str::limit($message->subject, 60) }}”</a>@endif</div>
    <form id="ticket-form" method="post" action="{{ route('tickets.store') }}" enctype="multipart/form-data" data-ajax data-draft="new:{{ $message?->id ?? 'blank' }}" data-matrix="{{ json_encode(config('ticketing.priority_matrix')) }}" class="stack">
        @csrf
        <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::ulid() }}">
        <input type="hidden" name="customer_id">
        @if($message)<input type="hidden" name="message_id" value="{{ $message->id }}">@endif

        <section class="sheet"><header><h2>Website và người gửi</h2></header><div class="in row g-3">
            <div class="col-md-6"><label class="form-label req" for="website">Website</label>
                <input class="form-control mb-2" type="search" data-filter="#website" placeholder="Gõ tên miền để lọc" aria-label="Lọc website">
                <select class="form-select" id="website" name="website_id" required><option value="">Chọn website</option>
                    @foreach($websites as $w)<option value="{{ $w->id }}" @selected($website?->id === $w->id)>{{ $w->domains->whereNull('released_at')->pluck('domain')->join(', ') ?: $w->name }} · {{ $w->customer->name }}</option>@endforeach</select>
                <div class="form-text">Khách hàng: <strong id="customer-name"></strong></div></div>
            <x-f col="col-md-3" name="environment" label="Môi trường bị ảnh hưởng" type="select" required value="production" :options="config('ticketing.environments')" />
            <x-f col="col-md-3" name="source" label="Nguồn" type="select" required value="email" :options="config('ticketing.sources')" />
            <div class="col-md-4" data-show="source=legacy"><x-f name="legacy_ref" label="Mã cũ hoặc dòng bảng tính" required hint="Việc tồn không tạo SLA và không nhắc hồi tố." /></div>
            <x-f col="col-md-4" name="contact_id" label="Liên hệ trong danh bạ" type="select" empty="Chưa có trong danh bạ" />
            <x-f col="col-md-4" name="sender_email" label="Email người gửi" type="email" :value="$message?->from_email" hint="Bắt buộc khi nguồn là email." />
            <x-f col="col-md-4" name="sender_name" label="Tên người gửi" :value="$message?->from_name" hint="Ghi đúng tên hiển thị trong thư." />
            <x-f col="col-md-4" name="received_at" label="Giờ nhận thực tế" type="datetime-local" required :value="vn_input($message?->received_at ?? now())" />
        </div></section>

        <section class="sheet"><header><h2>Yêu cầu</h2></header><div class="in row g-3">
            <div class="col-md-6"><label class="form-label req" for="category">Loại yêu cầu</label><select class="form-select" id="category" name="category_id" required><option value="">Chọn loại</option>
                @foreach($categories as $c)<option value="{{ $c->id }}" data-kind="{{ $c->form_kind }}" data-team="{{ $c->suggested_team_id }}" data-steps="{{ implode(' → ', $c->templates->where('is_active', true)->sortByDesc('version')->first()?->steps ?? []) }}">{{ $c->code }} · {{ $c->name }}</option>@endforeach</select><div class="form-text" id="category-steps"></div></div>
            <x-f col="col-md-6" name="subject" label="Tiêu đề" required maxlength="255" :value="$message ? \Illuminate\Support\Str::limit(preg_replace('/^((re|fw|fwd)\s*:\s*)+/i', '', $message->subject), 250, '') : ''" hint="Viết ngắn theo chức năng và biểu hiện." />
            <div class="col-12"><x-f name="description" label="Mô tả" type="textarea" rows="9" required :value="$message?->body" /><button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-insert="[name=description]" data-text="{{ config('ticketing.description_template') }}">Chèn mẫu mô tả</button></div>
            @foreach(config('ticketing.detail_forms') as $kind => $fields)
                @foreach($fields as $key => $text)<div class="col-md-6" data-show="category_id={{ $kind }}"><x-f name="details[{{ $key }}]" :label="$text" type="textarea" rows="2" /></div>@endforeach
            @endforeach
            <x-f col="col-md-6" name="files" label="Tệp đính kèm" type="file" hint="Tối đa 5 tệp, mỗi tệp 10 MB: ảnh, PDF, DOCX, XLSX, TXT. Có thể dán ảnh trực tiếp." />
            <x-f col="col-md-6" name="tags" label="Nhãn" placeholder="404, wpml, checkout" hint="Cách nhau bằng dấu phẩy." />
        </div></section>

        <section class="sheet"><header><h2>Hạng mục</h2><button type="button" class="btn btn-sm btn-outline-secondary" data-add-row="#items">Thêm hạng mục</button></header><div class="in">
            <p class="text-secondary">Thư có nhiều yêu cầu thì giữ đúng số thứ tự của khách. Để trống thì tiêu đề là hạng mục duy nhất.</p>
            <div id="items" class="d-grid gap-2"><template><div class="row g-2 border-top pt-2" data-row>
                <div class="col-3 col-md-1"><input class="form-control" type="text" name="items[__i][source_no]" placeholder="Số" aria-label="Số thứ tự của khách"></div>
                <div class="col-9 col-md-5"><input class="form-control" type="text" name="items[__i][title]" placeholder="Yêu cầu" aria-label="Yêu cầu" required></div>
                <div class="col-9 col-md-5"><input class="form-control" type="text" name="items[__i][acceptance_criteria]" placeholder="Tiêu chí đạt" aria-label="Tiêu chí đạt"></div>
                <div class="col-3 col-md-1"><button type="button" class="btn btn-outline-secondary w-100" data-remove-row>Bỏ</button></div></div></template></div>
            <h3 class="mt-4">Liên kết liên quan</h3>
            <div id="links" class="d-grid gap-2"><template><div class="row g-2" data-row>
                <div class="col-md-4"><input class="form-control" type="text" name="links[__i][label]" placeholder="Nhãn, ví dụ Trang lỗi" aria-label="Nhãn"></div>
                <div class="col-9 col-md-7"><input class="form-control" type="url" name="links[__i][url]" placeholder="https://" aria-label="Địa chỉ"></div>
                <div class="col-3 col-md-1"><button type="button" class="btn btn-outline-secondary w-100" data-remove-row>Bỏ</button></div></div></template></div>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-add-row="#links">Thêm liên kết</button>
        </div></section>

        <section class="sheet"><header><h2>Ưu tiên và hạn</h2></header><div class="in row g-3">
            <x-f col="col-md-4" name="impact" label="Ảnh hưởng" type="select" required value="feature" :options="config('ticketing.impacts')" />
            <x-f col="col-md-4" name="urgency" label="Độ khẩn" type="select" required value="workaround" :options="config('ticketing.urgencies')" />
            <div class="col-md-4"><x-f name="priority" label="Ưu tiên" type="select" required value="P2" :options="config('ticketing.priorities')" /><div class="form-text" id="priority-hint"></div></div>
            <x-f col="col-md-8" name="priority_reason" label="Lý do khi chọn khác gợi ý" />
            <x-f col="col-md-4" name="scope_status" label="Phạm vi" type="select" required value="unknown" :options="config('ticketing.scope_statuses')" />
            <div class="col-md-4 pt-md-4"><x-f name="is_urgent" label="Bật cờ khẩn" type="checkbox" /></div>
            <div class="col-md-8" data-show="is_urgent=1"><x-f name="urgent_reason" label="Lý do khẩn" required /></div>
            <x-f col="col-md-6" name="next_action" label="Việc tiếp theo" required value="Kiểm tra và cập nhật khách" />
            <x-f col="col-md-6" name="next_action_at" label="Mốc tiếp theo" type="datetime-local" required :value="vn_input(now()->addHours(2))" hint="Bắt buộc, kể cả khi chưa có SLA." />
            <x-f col="col-md-4" name="requested_due_at" label="Hạn khách đề nghị" type="datetime-local" />
            <x-f col="col-md-4" name="committed_due_at" label="Hạn đã thống nhất" type="datetime-local" />
            <x-f col="col-md-4" name="service_id" label="Dịch vụ áp dụng" type="select" empty="Chưa xác định" />
        </div></section>

        <section class="sheet"><header><h2>Phân công</h2></header><div class="in row g-3">
            <x-f col="col-md-6" name="support_owner_id" label="Đầu mối Support" type="select" required :value="auth()->id()" :options="$owners->pluck('name', 'id')" />
            <x-f col="col-md-6" name="related_code" label="Liên quan ticket" :value="$related" placeholder="CC-202612-000128" />
            @if(auth()->user()->allows('tickets.assign'))
            <div class="col-12"><x-f name="assign_now" label="Giao việc ngay sau khi tạo" type="checkbox" /></div>
            <div class="col-12" data-show="assign_now=1"><div class="row g-3">
                @include('tickets._assign', ['prefix' => 'assign', 'teamValue' => $website?->default_team_id])
                <x-f col="col-12" name="assign[handover]" label="Nội dung giao" type="textarea" hint="Điều đã kiểm tra, bằng chứng và việc cần làm." />
                <div class="col-md-6"><x-f name="assign[notify_email]" label="Gửi email giao việc" type="checkbox" value="1" /></div>
                <x-f col="col-md-6" name="assign[no_email_reason]" label="Lý do nếu không gửi email" />
            </div></div>
            @endif
        </div></section>
        <div class="d-flex gap-2"><button type="submit" class="btn btn-primary btn-lg">Tạo ticket</button><a class="btn btn-outline-secondary btn-lg" href="{{ session('tickets_url', route('tickets.index')) }}">Để sau</a></div>
    </form>
</x-layout>
