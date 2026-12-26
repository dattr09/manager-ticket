<x-layout :title="$ticket->code">
    @php($can = fn ($a) => isset($actions[$a]))
    @php($me = auth()->user())
    @php($status = $ticket->status->value)
    @php($canReply = $me->allows('tickets.reply') && $status !== 'CANCELLED')
    @php($itemOptions = $ticket->items->mapWithKeys(fn ($i) => [$i->id => "{$i->position}. ".\Illuminate\Support\Str::limit($i->title, 70)]))
    {{-- Lệnh chính theo bước, phần còn lại nằm trong menu --}}
    @php($primary = collect(['accept', 'start', 'submit-test', 'test-runs', 'resume', 'close', 'reopen', 'assign'])->filter($can)->reject(fn ($a) => ($a === 'reopen' && $status === 'RESOLVED') || ($a === 'assign' && $status !== 'NEW'))->first())
    @if($staleAssignment)<div class="alert alert-warning">Lượt giao trong email bạn mở đã kết thúc. Ticket hiện {{ $ticket->assignee ? "do {$ticket->assignee->name} giữ" : 'chưa giao cho ai' }}.</div>@endif
    <a class="d-inline-block mb-2" href="{{ session('tickets_url', route('tickets.index')) }}">Quay lại danh sách</a>

    <section class="sheet mb-3">
        <div class="ticket-head">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div class="wrap">
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-1"><span class="num fw-semibold">{{ $ticket->code }}</span><x-status :ticket="$ticket" /><x-priority :ticket="$ticket" />@if($ticket->cycle_no > 1)<span class="st">Vòng {{ $ticket->cycle_no }}</span>@endif @if($ticket->delivery_failed)<span class="st st-bad">Thư kết quả bị trả lại</span>@endif</div>
                    <h1>{{ $ticket->subject }}</h1>
                    <div class="text-secondary mt-1">{{ $ticket->website->domain }} · {{ label('environments', $ticket->environment) }} · {{ $ticket->customer->name }}</div>
                </div>
                <div class="acts">
                    @if($primary === 'accept')<x-do :ticket="$ticket" action="accept"><input type="hidden" name="assignment_id" value="{{ $ticket->currentAssignment->id }}"><button class="btn btn-primary w-100">Nhận việc</button></x-do>
                    @elseif($primary === 'start')<x-do :ticket="$ticket" action="start"><input type="hidden" name="start_timer" value="{{ $runningTimer ? 0 : 1 }}"><button class="btn btn-primary w-100">{{ $runningTimer ? 'Bắt đầu' : 'Bắt đầu và bấm giờ' }}</button></x-do>
                    @elseif($primary)<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#m-{{ $primary }}">{{ $actions[$primary] }}</button>@endif
                    @if($can('pass-test'))<button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-pass-test">Xác nhận đạt</button>@endif
                    @if($canReply)<a class="btn {{ $status === 'READY_TO_REPLY' ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('messages.create', $ticket) }}">{{ $status === 'READY_TO_REPLY' ? 'Gửi kết quả' : 'Phản hồi' }}</a>@endif
                    @if($status === 'IN_PROGRESS' && $can('wait'))<button class="btn btn-outline-secondary d-none d-md-inline-block" data-bs-toggle="modal" data-bs-target="#m-wait">Đặt chờ</button>@endif
                    @php($more = collect(['assign', 'return', 'request-transfer', 'fail-test', 'wait', 'rework', 'reopen', 'priority', 'schedule', 'update', 'support-owner', 'cancel'])->filter($can)->reject(fn ($a) => $a === $primary))
                    @if($more->isNotEmpty())<div class="dropdown dropup"><button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">Thêm</button><div class="dropdown-menu dropdown-menu-end">
                        @foreach($more as $a)@if($a === 'cancel')<div class="dropdown-divider"></div>@endif<button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#m-{{ $a }}">{{ $a === 'assign' && $ticket->assignee_id ? 'Chuyển nhóm hoặc giao lại' : $actions[$a] }}</button>@endforeach
                    </div></div>@endif
                </div>
            </div>
        </div>
        @if($ticket->next_action)<div class="next d-flex flex-wrap justify-content-between gap-2"><span class="wrap"><strong>Việc tiếp theo:</strong> {{ $ticket->next_action }}</span><strong @class(['num', 'late' => $ticket->next_action_at?->isPast()])>{{ vn($ticket->next_action_at) }}</strong></div>@endif
    </section>

    @if($runningTimer)
    <div class="sheet p-3 mb-3 d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div class="wrap">Bộ đếm của bạn đang chạy{{ $runningTimer->ticket_id !== $ticket->id ? ' ở '.$runningTimer->ticket->code : '' }}: {{ label('work_kinds', $runningTimer->kind) }} · <strong class="num" data-since="{{ $runningTimer->started_at->timestamp }}"></strong></div>
        <form method="post" action="{{ route('work-logs.stop', $runningTimer) }}" class="d-flex gap-2" data-ajax>@csrf<input class="form-control" type="text" name="description" placeholder="Đã làm gì" aria-label="Đã làm gì"><button class="btn btn-outline-secondary text-nowrap">Dừng giờ</button></form>
    </div>
    @endif

    <div class="ticket-grid">
        <div class="stack">
            @if($unhandled->isNotEmpty())
            <section class="sheet"><header><h2>Thư chưa xử lý</h2></header><div class="rows">
                @foreach($unhandled as $m)<div><div class="d-flex flex-wrap justify-content-between gap-2"><strong class="wrap">{{ $m->subject }}</strong><span class="num text-secondary small">{{ vn($m->received_at) }}</span></div><div class="text-secondary small">{{ $m->from_email }} · {{ label('inbound_purposes', $m->pivot->purpose) }}</div><div class="prose my-2">{{ \Illuminate\Support\Str::limit($m->body, 600) }}</div>
                    @if($can('handle-message'))<form method="post" action="{{ route('tickets.run', [$ticket, 'handle-message']) }}" data-ajax class="d-flex flex-wrap gap-2">@csrf<input type="hidden" name="message_id" value="{{ $m->id }}"><input class="form-control w-auto flex-grow-1" type="text" name="outcome" required placeholder="Đã xem và quyết định gì" aria-label="Đã xem và quyết định gì"><button class="btn btn-outline-secondary">Đánh dấu đã xử lý</button></form>@endif</div>@endforeach
            </div></section>
            @endif

            @if($ticket->openWaiting)
            <section class="sheet"><header><h2>{{ label('waiting_reasons', $ticket->openWaiting->reason) }}: {{ $ticket->openWaiting->waiting_for }}</h2><span class="num">Nhắc {{ vn($ticket->openWaiting->remind_at) }}</span></header><div class="in"><div class="prose">{{ $ticket->openWaiting->request }}</div>@if($ticket->openWaiting->external_ref)<div class="mt-2">Mã đối tác: {{ $ticket->openWaiting->external_ref }}</div>@endif</div></section>
            @endif

            @if($closeChecks)
            <section class="sheet"><header><h2>Điều kiện đóng</h2></header><ul class="list-unstyled in mb-0">@foreach($closeChecks as $c)<li class="mb-1"><span class="st {{ $c->ok ? 'st-done' : 'st-bad' }}">{{ $c->ok ? 'Đủ' : 'Thiếu' }}</span> {{ $c->label }}</li>@endforeach</ul></section>
            @endif

            @php($handoff = $ticket->handoffs->sortByDesc('id')->first())
            @if($handoff && in_array($status, ['TESTING', 'READY_TO_REPLY']))
            <section class="sheet"><header><h2>Bàn giao kiểm thử cho {{ $handoff->reviewer->name }}</h2><span>{{ label('environments', $handoff->environment) }}{{ $handoff->build_ref ? " · {$handoff->build_ref}" : '' }}</span></header><div class="in row g-3"><div class="col-md-6"><h3>Đã thay đổi</h3><div class="prose">{{ $handoff->changes }}</div></div><div class="col-md-6"><h3>Cách kiểm</h3><div class="prose">{{ $handoff->how_to_test }}</div></div></div></section>
            @endif

            @if(in_array($status, ['ASSIGNED', 'ACCEPTED', 'IN_PROGRESS']) && $ticket->currentAssignment?->handover)
            <section class="sheet"><header><h2>Nội dung bàn giao</h2><span class="text-secondary">{{ $ticket->currentAssignment->team->name }} · {{ vn($ticket->currentAssignment->assigned_at) }}</span></header><div class="in prose">{{ $ticket->currentAssignment->handover }}</div></section>
            @endif

            <section class="sheet"><header><h2>Yêu cầu</h2><span class="text-secondary">{{ $ticket->category->code }} · {{ $ticket->category->name }}</span></header>
                <div class="in"><div class="prose">{{ $ticket->description }}</div>
                @if($ticket->details)<dl class="facts mt-3">@foreach($ticket->details as $k => $v)<dt>{{ config("ticketing.detail_forms.{$ticket->category->form_kind}.$k", $k) }}</dt><dd class="prose">{{ $v }}</dd>@endforeach</dl>@endif</div></section>

            <section class="sheet"><header><h2>Hạng mục</h2>@if($can('items'))<button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-items">Thêm hạng mục</button>@endif</header>
                <div class="rows">@foreach($ticket->items as $item) @include('tickets._item') @endforeach</div></section>

            <section class="sheet">
                <ul class="nav nav-tabs px-2 pt-2" role="tablist">
                    @foreach(['t-talk' => 'Trao đổi', 't-test' => 'Kiểm thử ('.$ticket->items->sum(fn ($i) => $i->testRuns->count()).')', 't-time' => 'Giờ làm', 't-files' => 'Tệp ('.$ticket->attachments->count().')', 't-approve' => 'Duyệt và thay đổi', 't-history' => 'Lịch sử giao'] as $id => $name)
                    <li class="nav-item" role="presentation"><button class="nav-link @if($loop->first) active @endif" data-bs-toggle="tab" data-bs-target="#{{ $id }}" type="button" role="tab" aria-controls="{{ $id }}">{{ $name }}</button></li>@endforeach
                </ul>
                <div class="tab-content">
                    <div class="tab-pane show active" id="t-talk" role="tabpanel">@include('tickets._talk')</div>
                    <div class="tab-pane" id="t-test" role="tabpanel">@include('tickets._tests')</div>
                    <div class="tab-pane" id="t-time" role="tabpanel">@include('tickets._time')</div>
                    <div class="tab-pane" id="t-files" role="tabpanel">@include('tickets._files')</div>
                    <div class="tab-pane" id="t-approve" role="tabpanel">@include('tickets._approvals')</div>
                    <div class="tab-pane" id="t-history" role="tabpanel">@include('tickets._history')</div>
                </div>
            </section>
        </div>
        <aside class="stack">@include('tickets._side')</aside>
    </div>
    @include('tickets._modals')
</x-layout>
