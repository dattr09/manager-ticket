<x-layout title="Phản hồi khách">
    <div class="page-head"><h1>Dev đã xong, chờ phản hồi khách</h1></div>
    <div class="stack">
    @forelse($groups as $id => ['customer' => $customer, 'tickets' => $tickets, 'message' => $message])
        <section class="sheet"><header><h2><a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a></h2><span class="small">{{ collect([$customer->contact_name, $customer->phone, $customer->email])->filter()->join(' · ') ?: 'Chưa có thông tin liên hệ' }}</span></header>
            <form method="post" action="{{ route('replies.save') }}" data-ajax autocomplete="off">@csrf
            <div class="rows">
            @foreach($tickets as $t)
                <div class="pick"><input class="form-check-input" type="checkbox" name="ids[]" value="{{ $t->id }}" id="r{{ $t->id }}" checked>
                    <div class="wrap"><label for="r{{ $t->id }}"><strong>Ý {{ $t->number }}</strong> {{ $t->title(220) }}</label>
                        <div class="small text-secondary">{{ $t->dev_done_by ?: 'Dev' }} báo xong {{ vn($t->dev_done_at) }} · khách gửi qua {{ label('sources', $t->source) }}@if($t->deadline) · deadline {{ $t->deadline->format('d/m') }}@if($t->isLate()) <span class="late">quá hạn</span>@endif @endif</div>
                        @if($t->dev_note)<details class="small mt-1"><summary>Kỹ thuật note</summary><x-rich :text="$t->dev_note" /></details>@endif</div>
                    <a class="small" href="{{ route('tickets.show', $t) }}">Chi tiết</a></div>
            @endforeach
            <details><summary>Tin mẫu gửi khách</summary><textarea class="form-control mt-2" id="msg-{{ $id }}" rows="{{ 4 + $tickets->count() }}" aria-label="Tin mẫu gửi {{ $customer->name }}">{{ $message }}</textarea><button class="btn btn-sm btn-outline-secondary mt-2" type="button" data-copy="#msg-{{ $id }}">Sao chép tin</button></details>
            </div>
            <footer class="in border-top d-flex flex-wrap gap-2"><button class="btn btn-primary" name="to" value="done">Đã phản hồi khách</button>
                <span class="flex-grow-1"></span><input class="form-control reason" name="reason" maxlength="300" placeholder="Lý do trả lại, dev sẽ thấy" aria-label="Lý do trả lại dev"><button class="btn btn-outline-secondary" name="to" value="doing">Trả lại dev</button></footer>
            </form></section>
    @empty<section class="sheet"><p class="in mb-0">Không có việc nào chờ phản hồi. Khi dev bấm Done, yêu cầu sẽ hiện ở đây.</p></section>
    @endforelse
    @if($recent->isNotEmpty())<section class="sheet"><header><h2>Đã phản hồi trong 7 ngày qua</h2></header><div class="rows">@foreach($recent->groupBy('customer_id') as $items)<div><div class="d-flex flex-wrap justify-content-between gap-2"><a class="fw-semibold" href="{{ route('customers.show', [$items->first()->customer, 'all' => 1]) }}">{{ $items->first()->customer->name }}</a><span class="small text-secondary num">{{ vn($items->max('done_at')) }}</span></div><x-items :tickets="$items->sortBy('number')" :url="route('customers.show', [$items->first()->customer, 'all' => 1])" /></div>@endforeach</div></section>@endif
    </div>
</x-layout>
