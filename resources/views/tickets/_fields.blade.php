<x-f col="col-12" name="content" label="Yêu cầu của khách" type="textarea" rows="7" required :value="$ticket->content" placeholder="Dán nguyên nội dung khách gửi" />
@if($ticket->exists)<x-f col="col-6 col-lg-3" name="received_on" label="Ngày gửi" type="date" required :value="$ticket->received_on?->format('Y-m-d')" />@endif
<x-f :col="$ticket->exists ? 'col-6 col-lg-3' : 'col-6'" name="deadline" label="Deadline với khách" type="date" :value="$ticket->deadline?->format('Y-m-d')" />
<x-f :col="$ticket->exists ? 'col-6 col-lg-3' : 'col-6'" name="source" label="Nhận qua" type="select" :options="config('ticketing.sources')" required :value="$ticket->source" />
@if($ticket->exists)<x-f col="col-6 col-lg-3" name="status" label="Trạng thái" type="select" :options="config('ticketing.statuses')" required :value="$ticket->status" />@endif
<x-f col="col-md-6" name="dev_group_id" label="Mảng" type="select" :options="$groups" empty="Chưa chọn" :value="$ticket->dev_group_id" />
<x-f col="col-md-6" name="assignee" label="Nhân sự thực hiện" type="select" empty="Chưa chọn" data-people="1">
    @foreach($people as $group => $names)<optgroup label="{{ $group }}">@foreach($names as $name)<option value="{{ $name }}" @selected($name === $ticket->assignee)>{{ $name }}</option>@endforeach</optgroup>@endforeach
</x-f>
<x-f col="col-12" name="files" label="Ảnh, tệp đính kèm" type="file" hint="Có thể dán ảnh chụp từ Zalo (Ctrl+V hoặc ⌘V) vào ô bất kỳ. Tối đa 5 tệp mỗi lần, mỗi tệp 10 MB." />
