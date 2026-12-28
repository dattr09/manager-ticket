<?php

namespace Tests\Feature;

use App\Models\Setting;
use Tests\SupportTestCase;

class IpAllowListTest extends SupportTestCase
{
    private function fromIp(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_everyone_can_open_the_site_until_a_list_is_saved(): void
    {
        $this->fromIp('198.51.100.9')->get('/login')->assertOk();
        $this->support('admin')->fromIp('203.0.113.5')->get('/settings')->assertSee('Đang tắt')->assertSee('203.0.113.5');
    }

    public function test_only_listed_addresses_open_support_pages_and_dev_links(): void
    {
        $link = '/'.$this->customer()->share_token;
        $this->support('admin')->fromIp('203.0.113.5')->post('/settings/allowed-ips', ['allowed_ips' => "203.0.113.5 # Văn phòng\n198.51.100.0/24, 2001:db8:1:2::/64"])->assertSessionHasNoErrors()->assertRedirect('/settings');
        $this->app['auth']->forgetGuards();
        foreach (['203.0.113.5', '198.51.100.77', '2001:db8:1:2:aaaa::1'] as $ip) {
            $this->fromIp($ip)->get('/login')->assertOk();
            $this->fromIp($ip)->get($link)->assertRedirect('/login');
        }
        foreach (['203.0.113.6', '2001:db8:1:3::1'] as $ip) {
            $this->fromIp($ip)->get('/login')->assertForbidden()->assertSee('chỉ mở trong mạng nội bộ')->assertSee($ip)->assertHeader('Content-Security-Policy');
            $this->fromIp($ip)->get($link)->assertForbidden()->assertDontSee('Trường học Mẫu');
            $this->fromIp($ip)->postJson('/login')->assertForbidden()->assertJsonStructure(['message']);
            $this->support('admin')->fromIp($ip)->get('/')->assertForbidden();
        }
        // Tự ghi X-Forwarded-For không qua mặt được.
        $this->fromIp('203.0.113.6')->get('/login', ['X-Forwarded-For' => '203.0.113.5'])->assertForbidden();
    }

    public function test_a_mistake_cannot_lock_out_the_person_saving(): void
    {
        $this->support('admin')->fromIp('203.0.113.5');
        foreach (['198.51.100.1', 'van-phong', '203.0.113.5/99', '0.0.0.0/0', '203.0.113.5/'] as $bad) {
            $this->post('/settings/allowed-ips', ['allowed_ips' => $bad])->assertSessionHasErrors('allowed_ips');
        }
        // Sau Cloudflare mà chưa cấu hình, mọi người mang chung IP của Cloudflare.
        $this->post('/settings/allowed-ips', ['allowed_ips' => '203.0.113.5'], ['CF-Connecting-IP' => '198.51.100.1'])->assertSessionHasErrors('allowed_ips');
        $this->assertNull(Setting::read('allowed_ips'));
    }

    public function test_limit_can_be_removed_from_settings_or_env(): void
    {
        Setting::put('allowed_ips', '203.0.113.5');
        $this->fromIp('198.51.100.1')->get('/login')->assertForbidden();
        config(['ticketing.ip_check' => false]);
        $this->fromIp('198.51.100.1')->get('/login')->assertOk();
        config(['ticketing.ip_check' => true]);
        $this->support('admin')->fromIp('203.0.113.5')->post('/settings/allowed-ips', ['allowed_ips' => " \n# trống"])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->fromIp('198.51.100.1')->get('/login')->assertOk();
    }

    public function test_only_admins_change_the_list(): void
    {
        $this->support()->post('/settings/allowed-ips', ['allowed_ips' => '127.0.0.1'])->assertForbidden();
    }
}
