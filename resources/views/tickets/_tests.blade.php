<div class="rows">
@php($runs = $ticket->items->flatMap(fn ($i) => $i->testRuns->map(fn ($r) => [$i, $r]))->sortByDesc(fn ($x) => $x[1]->id))
@forelse($runs as [$item, $run])
    <div><div class="d-flex flex-wrap justify-content-between gap-2"><span class="wrap"><span class="st {{ ['pass' => 'st-done', 'fail' => 'st-bad', 'blocked' => 'st-wait'][$run->result] }}">{{ ['pass' => 'Đạt', 'fail' => 'Chưa đạt', 'blocked' => 'Bị chặn'][$run->result] }}</span> <strong>{{ $item->position }}. {{ $item->title }}</strong></span><span class="text-secondary small num">{{ $run->tester->name }} · {{ vn($run->tested_at) }}</span></div>
        <div class="text-secondary small">Vòng {{ $run->cycle_no }} · {{ label('environments', $run->environment) }}{{ $run->build_ref ? " · bản {$run->build_ref}" : '' }}{{ $run->device ? " · {$run->device}" : '' }}{{ $run->item_revision !== $item->revision ? ' · đã hết hiệu lực vì có bản sửa mới' : '' }}</div>
        <div class="prose">{{ $run->actual }}</div><div class="wrap">Bằng chứng: {{ $run->evidence }}</div></div>
@empty<div>Chưa có lần kiểm nào.</div>@endforelse
</div>
