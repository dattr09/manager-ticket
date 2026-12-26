@props(['tickets'])
<table class="table table-hover tickets">
    <thead><tr><th>Mã</th><th>Website và yêu cầu</th><th>Trạng thái</th><th>Người xử lý</th><th>Mốc tiếp theo</th></tr></thead>
    <tbody>
    @foreach($tickets as $t)
        <tr>
            <td class="num text-nowrap"><a href="{{ route('tickets.show', $t) }}">{{ $t->code }}</a></td>
            <td class="wrap"><a class="subject" href="{{ route('tickets.show', $t) }}">{{ $t->subject }}</a><div class="text-secondary small">{{ $t->website->domain }}@if($t->unhandled_count ?? 0) · <strong class="late">{{ $t->unhandled_count }} thư chưa xử lý</strong>@endif</div></td>
            <td><x-priority :ticket="$t" /> <x-status :ticket="$t" /></td>
            <td class="wrap">{{ $t->assignee?->name ?? 'Chưa giao' }}<div class="text-secondary small">{{ $t->team?->name }}</div></td>
            <td class="wrap"><x-due :ticket="$t" /></td>
        </tr>
    @endforeach
    </tbody>
</table>
