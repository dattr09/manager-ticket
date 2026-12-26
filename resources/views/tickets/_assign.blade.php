@php($prefix = $prefix ?? '')
@php($n = fn ($name) => $prefix ? "{$prefix}[$name]" : $name)
@php($teamId = 'x'.\Illuminate\Support\Str::random(6))
<div class="col-md-6"><label class="form-label req" for="{{ $teamId }}">Nhóm xử lý</label>
    <select class="form-select" id="{{ $teamId }}" name="{{ $n('team_id') }}" required><option value="">Chọn nhóm</option>
        @foreach($teams as $team)<option value="{{ $team->id }}" data-default="{{ $team->default_assignee_id }}" @selected(($teamValue ?? null) === $team->id)>{{ $team->name }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label req" for="{{ $teamId }}m">Người nhận</label>
    <select class="form-select" id="{{ $teamId }}m" name="{{ $n('assignee_id') }}" data-members="{{ $n('team_id') }}" required><option value="">Chọn người</option>
        @foreach($members as $team => $list)@foreach($list as $m)<option value="{{ $m->id }}" data-team="{{ $team }}" data-email="{{ $m->email }}" data-verified="{{ $m->email_verified_at ? 1 : '' }}">{{ $m->name }}</option>@endforeach @endforeach</select>
    <div class="form-text" data-recipient></div></div>
