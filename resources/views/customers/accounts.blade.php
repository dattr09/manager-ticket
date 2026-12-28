<x-layout :title="'Tài khoản truy cập '.$customer->name">
    <a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
    <div class="page-head mt-2"><h1>Tài khoản truy cập</h1></div>
    <form method="post" action="{{ route('customers.accounts.save', $customer) }}" data-ajax autocomplete="off" class="sheet form-page">@csrf
        <div class="in"><x-f name="accounts" label="CMS, hosting, FTP" type="textarea" rows="14" :value="$customer->accounts" spellcheck="false" class="mono" hint="Được mã hóa khi lưu. Dev được giao khách này thấy khi bấm xem, lúc khách còn việc bên dev. Mỗi lần xem đều được ghi nhật ký." /></div>
        <footer class="in border-top"><button class="btn btn-primary">Lưu tài khoản</button></footer>
    </form>
</x-layout>
