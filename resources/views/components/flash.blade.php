@if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if(session('warning'))<div class="alert alert-warning" role="alert">{{ session('warning') }}</div>@endif
@if(session('error') || $errors->any())
<div class="alert alert-danger" role="alert">
    {{ session('error') ?? 'Cần sửa trước khi lưu:' }}
    @if($errors->any() || session('error_details'))
        <ul class="mb-0">@foreach([...$errors->all(), ...(session('error_details') ?? [])] as $line)<li>{{ $line }}</li>@endforeach</ul>
    @endif
</div>
@endif
