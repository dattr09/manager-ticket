<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\SupportTestCase;

class CustomerTest extends SupportTestCase
{
    /** @return array<string, array{string, ?string}> */
    public static function links(): array
    {
        return [
            'trang con' => ['https://www.Truong.example.com/lien-he?a=1#b', 'Trường học Mẫu'],
            'không có giao thức' => ['truong.example.com/tin-tuc', 'Trường học Mẫu'],
            'có cổng' => ['http://truong.example.com:8080/', 'Trường học Mẫu'],
            'tên miền phụ' => ['https://en.truong.example.com/', 'Trường học Mẫu'],
            'gõ tên' => ['trường học mẫu', 'Trường học Mẫu'],
            'tên miền lạ' => ['https://xa.example.org', null],
            'chỉ giống phần đuôi' => ['https://motruong.example.com', null],
            'chèn tên miền giả' => ['https://xa.example.org/truong.example.com', null],
        ];
    }

    #[DataProvider('links')]
    public function test_link_finds_the_customer(string $input, ?string $name): void
    {
        $this->assertSame($name, $this->support()->getJson('/customers/lookup?q='.urlencode($input))->assertOk()->json('customer.name'));
    }

    public function test_lookup_returns_devs_and_never_accounts(): void
    {
        $response = $this->support()->getJson('/customers/lookup?q=truong.example.com')->assertJsonPath('customer.devs', ['An']);
        $this->assertStringNotContainsString('day-la-du-lieu-gia', $response->content());
    }

    public function test_customers_sharing_a_domain_are_told_apart_by_path(): void
    {
        Customer::create(['name' => 'Chi nhánh', 'website_url' => 'https://truong.example.com/chi-nhanh']);
        $this->assertSame('Chi nhánh', Customer::locate('https://truong.example.com/chi-nhanh/lien-he')->name);
        $this->assertSame('Trường học Mẫu', Customer::locate('https://truong.example.com/chi-nhanh-2')->name);
        $this->support()->post('/customers', ['name' => 'Trùng', 'website_url' => 'http://www.truong.example.com/', 'is_active' => 1])->assertSessionHasErrors('website_url');
    }

    public function test_ticket_from_a_link_is_new_and_dated_today(): void
    {
        $this->support()->post('/tickets', ['customer' => 'https://truong.example.com/a', 'content' => 'Sửa', 'source' => 'zalo', 'assignee' => 'An', 'status' => 'done', 'received_on' => '2020-01-01'])->assertSessionHasNoErrors();
        $ticket = Ticket::latest('id')->first();
        $this->assertSame(['Trường học Mẫu', 'new', '2026-12-28', 'An'], [$ticket->customer->name, $ticket->status, $ticket->received_on->format('Y-m-d'), $ticket->assignee]);
    }

    public function test_unknown_link_needs_a_name_and_is_remembered(): void
    {
        $input = $this->ticketInput(['customer' => 'https://www.moi.example.org/trang?x=1']);
        $this->support()->post('/tickets', $input)->assertSessionHasErrors('customer_name');
        $this->support()->post('/tickets', $input + ['customer_name' => 'Trường học Mẫu'])->assertSessionHasErrors('customer_name');
        // Khách đã có tên nhưng chưa có website thì được gắn website, không tạo trùng.
        Customer::create(['name' => 'Khách Tên Thôi']);
        $this->support()->post('/tickets', $input + ['customer_name' => 'Khách Tên Thôi'])->assertSessionHasNoErrors();
        $this->assertSame('https://moi.example.org', $this->customer('Khách Tên Thôi')->website_url);
        $this->assertSame('Khách Tên Thôi', Customer::locate('moi.example.org/khac')->name);
    }

    public function test_customer_is_created_with_people_and_accounts_then_returns_to_the_ticket(): void
    {
        $this->support()->get('/customers/create?ticket=1&website=moi.example.org')->assertOk()->assertSee('https://moi.example.org');
        $response = $this->support()->post('/customers', ['name' => 'Đủ thông tin', 'website_url' => 'https://moi.example.org', 'pm' => 'P', 'account_manager' => 'A', 'devs' => " Bình ,An\nBình", 'accounts' => 'bi-mat-gia', 'is_active' => 1, 'ticket' => 1]);
        $customer = $this->customer('Đủ thông tin');
        $response->assertRedirect(route('tickets.create', ['customer' => $customer->id]));
        $this->assertSame(['Bình, An', 'bi-mat-gia'], [$customer->devs, $customer->accounts]);
        $this->support()->get("/tickets/create?customer={$customer->id}")->assertSeeInOrder(['Dev của khách', 'Bình', 'An', 'Team Support', 'Support demo'])->assertDontSee('Ngày gửi')->assertDontSee('name="status"', false);
        // Sửa khách không được xóa mất tài khoản đã lưu.
        $this->support()->post("/customers/{$customer->id}", ['name' => 'Đủ thông tin', 'is_active' => 1, 'accounts' => ''])->assertSessionHasNoErrors();
        $this->assertSame('bi-mat-gia', $customer->refresh()->accounts);
    }

    public function test_editing_keeps_a_person_who_is_no_longer_listed(): void
    {
        $ticket = $this->customer()->tickets()->first();
        $ticket->update(['assignee' => 'Người cũ']);
        $this->support()->get("/tickets/{$ticket->id}")->assertSee('<option value="Người cũ" selected', false)->assertSee('Ngày gửi');
    }
}
