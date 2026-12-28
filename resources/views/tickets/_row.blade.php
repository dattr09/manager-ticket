{{-- Một ý, một hàng. Bấm dấu cộng thì app.js chép hàng cuối thành hàng mới. --}}
<div class="line" data-row>
    <label class="c-content"><span class="req">Yêu cầu của khách</span><textarea class="form-control" name="items[0][content]" rows="2" required maxlength="20000" placeholder="Dán nguyên nội dung khách gửi" @if($customer) autofocus @endif></textarea></label>
    <label class="c-deadline"><span>Deadline với khách</span><input class="form-control" type="date" name="items[0][deadline]"></label>
    <label class="c-note"><span>Support note</span><textarea class="form-control" name="items[0][support_note]" rows="2" maxlength="10000" data-no-draft="1"></textarea></label>
    <label class="c-effort"><span>Số giờ</span><input class="form-control" type="text" name="items[0][effort]" maxlength="60"></label>
    <label class="c-group"><span>Mảng</span><select class="form-select" name="items[0][dev_group_id]"><option value="">Chưa chọn</option>@foreach($groups as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
    <label class="c-people"><span>Người thực hiện</span><select class="form-select" name="items[0][assignee]" data-people><option value="">Chưa chọn</option>@foreach($people as $group => $names)<optgroup label="{{ $group }}">@foreach($names as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach</optgroup>@endforeach</select></label>
    <div class="c-remove"><button class="btn btn-link" type="button" data-remove-row aria-label="Bỏ ý này" title="Bỏ ý này" hidden>✕</button></div>
</div>
