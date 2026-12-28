<x-layout :title="$user->exists ? $user->name : 'Thêm tài khoản'">
    <a href="{{ route('settings') }}">Cài đặt</a>
    <div class="page-head mt-2"><h1>{{ $user->exists ? $user->name : 'Thêm tài khoản' }}</h1></div>
    <form method="post" action="{{ route('users.save', $user->exists ? $user : null) }}" data-ajax class="sheet form-page">@csrf
        <div class="in row gy-3">
            <x-f col="col-md-6" name="role" label="Loại tài khoản" type="select" required :options="['support' => 'Support', 'admin' => 'Support, có quyền quản trị', 'dev' => 'Dev']" :value="$user->is_dev ? 'dev' : ($user->is_admin ? 'admin' : 'support')" hint="Dev chỉ thấy phiếu của khách được giao, không vào được phần của Support và không cần xác thực hai lớp." />
            <x-f col="col-md-6" name="name" label="Tên" required :value="$user->name" list="dev-names" autocomplete="off" hint="Tên dev hiện ngay ở form khách và form yêu cầu. Đổi tên ở đây thì các chỗ đó đổi theo." />
            @if($devNames)<x-f col="col-md-6" name="replaces" label="Dev này đang được ghi là" type="select" :options="array_combine($devNames, $devNames)" empty="Không có, hoặc trùng tên ở trên" hint="Chỉ dùng cho dev. Chọn tên cũ thì tên đó ở mọi khách và yêu cầu được đổi thành tên tài khoản." />@endif
            <datalist id="dev-names">@foreach($devNames as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
            <x-f col="col-md-6" name="email" label="Email" type="email" required :value="$user->email" />
            <x-f col="col-md-6" name="temporary_password" label="Mật khẩu tạm" type="password" :required="! $user->exists" autocomplete="new-password" hint="Ít nhất 10 ký tự, có chữ và số. Người dùng phải đổi ở lần đăng nhập đầu." />
            <div class="col-md-6 pt-md-4"><x-f name="is_active" label="Đang hoạt động" type="checkbox" :value="$user->is_active" /></div>
        </div>
        <footer class="in border-top"><button class="btn btn-primary">Lưu tài khoản</button></footer>
    </form>
    @if($user->mfa_confirmed_at)<form method="post" action="{{ route('users.reset-mfa', $user) }}" class="d-flex flex-wrap gap-2 mt-3">@csrf<input class="form-control w-auto" type="password" name="current_password" required placeholder="Mật khẩu của bạn" aria-label="Mật khẩu của bạn" autocomplete="current-password"><button class="btn btn-outline-secondary">Đặt lại xác thực hai lớp</button></form>@endif
</x-layout>
