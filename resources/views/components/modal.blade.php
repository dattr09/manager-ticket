@props(['id', 'title', 'action', 'submit' => 'Lưu', 'method' => null, 'draft' => null, 'danger' => false, 'version' => null, 'size' => 'modal-lg'])
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down {{ $size }}">
        <form class="modal-content" method="post" action="{{ $action }}" enctype="multipart/form-data" data-ajax @if($draft) data-draft="{{ $draft }}" @endif>
            @csrf
            @if($method) @method($method) @endif
            <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::ulid() }}">
            @if($version)<input type="hidden" name="expected_version" value="{{ $version }}">@endif
            <div class="modal-header">
                <h2 class="modal-title" id="{{ $id }}-title">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body"><div class="row">{{ $slot }}</div></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Để sau</button>
                <button type="submit" class="btn {{ $danger ? 'btn-danger' : 'btn-primary' }}">{{ $submit }}</button>
            </div>
        </form>
    </div>
</div>
