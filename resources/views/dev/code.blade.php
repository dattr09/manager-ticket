<x-layout title="Nhập mã" dev>
    <div class="login">
        <h1 class="mb-3">Nhập mã để mở phiếu yêu cầu</h1>
        <form method="post" action="{{ route('dev.unlock', $token) }}" class="d-grid gap-3" autocomplete="off">@csrf
            <x-flash />
            <x-f name="access_code" label="Mã 6 số" required inputmode="numeric" maxlength="7" autofocus class="code-input num" hint="Team Support gửi mã này cho bạn." />
            <button class="btn btn-primary">Mở phiếu</button>
        </form>
    </div>
</x-layout>
