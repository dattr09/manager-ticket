<section class="sheet"><header><h2>Người phụ trách</h2></header><dl class="facts in">
    <dt>Support</dt><dd>{{ $ticket->supportOwner->name }}</dd>
    <dt>Nhóm</dt><dd>{{ $ticket->team?->name ?? 'Chưa giao' }}</dd>
    <dt>Xử lý</dt><dd>{{ $ticket->assignee?->name ?? 'Chưa giao' }}@if($status === 'ASSIGNED')<div class="small @if($ticket->currentAssignment?->accept_due_at?->isPast()) late @endif">Cần nhận trước {{ vn($ticket->currentAssignment?->accept_due_at, 'H:i d/m') }}</div>@endif</dd>
    <dt>Kiểm thử</dt><dd>{{ $ticket->reviewer?->name ?? '—' }}</dd>
    @if($ticket->participants->isNotEmpty())<dt>Phối hợp</dt><dd>@foreach($ticket->participants as $p)<div>{{ $p->user->name }}{{ $p->can_work ? '' : ' (theo dõi)' }}{{ $p->expires_at ? ' đến '.vn($p->expires_at, 'd/m') : '' }}@if($can('participants'))<form method="post" action="{{ route('tickets.run', [$ticket, 'participants']) }}" data-ajax class="d-inline">@csrf<input type="hidden" name="user_id" value="{{ $p->user_id }}"><input type="hidden" name="remove" value="1"> <button class="btn btn-link btn-sm p-0">Bỏ</button></form>@endif</div>@endforeach</dd>@endif
    </dl>@if($can('participants'))<div class="px-3 pb-3"><button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-participants">Thêm người phối hợp</button></div>@endif</section>

<section class="sheet"><header><h2>Thời hạn</h2></header><div class="in">
    @forelse($slaRows as $row)
        @php($t = $row['target'])
        <div class="mb-3"><div class="d-flex justify-content-between gap-2"><span>{{ label('sla_types', $t->type) }}{{ $ticket->cycle_no > 1 ? " · vòng {$t->cycle_no}" : '' }}</span><span class="num">{{ vn($t->due_at, 'H:i d/m') }}</span></div>
            @if($t->state !== 'cancelled')<progress class="meter {{ $t->breached_at ? 'late' : ($row['percent'] >= 75 && $t->state === 'running' ? 'warn' : '') }}" max="100" value="{{ min(100, max(0, $row['percent'])) }}">{{ $row['percent'] }}%</progress>@endif
            <small @class(['late' => $t->breached_at])>@if($t->state === 'met'){{ $t->breached_at ? 'Hoàn thành trễ' : 'Đúng hạn' }}, {{ vn($t->met_at, 'H:i d/m') }}@elseif($t->state === 'cancelled')Đã hủy @elseif($t->state === 'paused')Đang tạm dừng, còn {{ hms($row['remaining']) }}@else{{ $row['remaining'] >= 0 ? 'Còn '.hms($row['remaining']) : 'Trễ '.hms(-$row['remaining']) }} giờ làm việc @endif</small></div>
    @empty<p class="mb-3"><strong>Chưa thiết lập SLA.</strong> Đang theo mốc nội bộ.</p>@endforelse
    <dl class="facts"><dt>Nhận lúc</dt><dd class="num">{{ vn($ticket->received_at) }}</dd><dt>Phản hồi đầu</dt><dd class="num">{{ vn($ticket->first_response_at) }}</dd><dt>Khách đề nghị</dt><dd class="num">{{ vn($ticket->requested_due_at) }}</dd><dt>Đã thống nhất</dt><dd class="num">{{ vn($ticket->committed_due_at) }}</dd></dl>
</div></section>

<section class="sheet"><header><h2>Website và khách</h2></header><dl class="facts in">
    <dt>Website</dt><dd>@if($me->allows('directory.view') && $me->canSeeCustomer($ticket->customer_id))<a href="{{ route('websites.show', $ticket->website) }}">{{ $ticket->website->domain }}</a>@else{{ $ticket->website->domain }}@endif</dd>
    <dt>Nền tảng</dt><dd>{{ $ticket->website->platform ?? 'Chưa xác định' }}</dd><dt>Hosting</dt><dd>{{ $ticket->website->hosting_provider ?? 'Chưa xác định' }}</dd>
    <dt>Người gửi</dt><dd>{{ $ticket->sender_name }} {{ $ticket->sender_email }}@if(! $ticket->contact?->verified_at && $ticket->sender_email) <span class="st st-wait">Chưa xác minh</span>@endif</dd>
    <dt>Phạm vi</dt><dd>{{ label('scope_statuses', $ticket->scope_status) }}</dd><dt>Dịch vụ</dt><dd>{{ $ticket->service ? label('service_kinds', $ticket->service->kind).($ticket->service->ends_on ? ' đến '.$ticket->service->ends_on->format('d/m/Y') : '') : 'Chưa gắn' }}</dd>
    @if($ticket->legacy_ref)<dt>Mã cũ</dt><dd>{{ $ticket->legacy_ref }}</dd>@endif
    @if($ticket->tags->isNotEmpty())<dt>Nhãn</dt><dd>@foreach($ticket->tags as $tag)<a class="me-1" href="{{ route('tickets.index', ['view' => 'all', 'tag' => $tag->name]) }}">{{ $tag->name }}</a>@endforeach</dd>@endif
</dl>
@if($websiteHistory->isNotEmpty())<div class="px-3 pb-3"><h3>Gần đây trên website này</h3>@foreach($websiteHistory as $h)<div class="wrap small mb-1"><a href="{{ route('tickets.show', $h) }}">{{ $h->subject }}</a> · {{ $h->status->label() }}</div>@endforeach</div>@endif</section>

<section class="sheet"><header><h2>Liên kết</h2>@if($can('links'))<button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-links">Thêm</button>@endif</header><div class="in">
    @foreach($ticket->links as $l)<div class="wrap mb-1"><a href="{{ $l->url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $l->label }}</a></div>@endforeach
    @foreach($ticket->relationsOut->where('type', '<>', 'duplicate_of') as $r)<div class="mb-1">{{ $r->type === 'blocks' ? 'Phải xong trước' : 'Liên quan' }} <a href="{{ route('tickets.show', $r->target) }}">{{ $r->target->code }}</a></div>@endforeach
    @foreach($ticket->relationsIn as $r)<div class="mb-1">{{ ['blocks' => 'Đang chờ', 'related' => 'Liên quan', 'duplicate_of' => 'Mã trùng'][$r->type] }} <a href="{{ route('tickets.show', $r->source) }}">{{ $r->source->code }}</a> · {{ $r->source->status->label() }}@if($r->waived_reason)<div class="small">Miễn trừ: {{ $r->waived_reason }}</div>@elseif($r->type === 'blocks' && $can('waive-relation'))<div><a href="#" role="button" class="small" data-bs-toggle="modal" data-bs-target="#waive-{{ $r->id }}">Miễn trừ</a></div>@endif</div>@endforeach
    @foreach($ticket->relationsOut->where('type', 'duplicate_of') as $r)<div class="mb-1">Trùng với <a href="{{ route('tickets.show', $r->target) }}">{{ $r->target->code }}</a></div>@endforeach
    @if($can('relations'))<button class="btn btn-sm btn-outline-secondary mt-2" data-bs-toggle="modal" data-bs-target="#m-relations">Liên kết ticket</button> <a class="btn btn-sm btn-outline-secondary mt-2" href="{{ route('tickets.create', ['website' => $ticket->website_id, 'related' => $ticket->code]) }}">Tách ticket mới</a>@endif
</div></section>
