<?php

namespace Tests\Unit;

use App\Services\Sla\WorkingTime;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Các ví dụ tính hạn trong mục 6.3 của đặc tả. */
class WorkingTimeTest extends TestCase
{
    private const DAY = [['08:30', '12:00'], ['13:00', '17:00']];

    private function calendar(array $exceptions = []): WorkingTime
    {
        return new WorkingTime(['timezone' => 'Asia/Ho_Chi_Minh', 'is_24x7' => false, 'weekly' => array_fill(1, 5, self::DAY), 'exceptions' => $exceptions]);
    }

    private static function vn(string $at): CarbonImmutable
    {
        return CarbonImmutable::parse($at, 'Asia/Ho_Chi_Minh');
    }

    #[DataProvider('dues')]
    public function test_cong_gio_lam_viec(string $from, float $hours, string $due, array $exceptions = []): void
    {
        $this->assertSame($due, $this->calendar($exceptions)->add(self::vn($from), (int) ($hours * 3600))->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'));
    }

    public static function dues(): array
    {
        return [
            'cuối thứ Sáu sang thứ Hai' => ['2026-12-11 16:00', 4, '2026-12-14 11:30'],
            'ngoài ca bắt đầu thứ Hai' => ['2026-12-11 18:00', 4, '2026-12-14 13:30'],
            'hạn gốc qua giờ trưa' => ['2026-12-14 11:30', 4, '2026-12-14 16:30'],
            'hạn trùng cuối ca' => ['2026-12-14 08:30', 7.5, '2026-12-14 17:00'],
            'bỏ ngày nghỉ' => ['2026-12-31 16:00', 2, '2027-01-04 09:30', ['2027-01-01' => null]],
            'ngày làm bù thứ Bảy' => ['2026-12-11 16:00', 2, '2026-12-12 09:30', ['2026-12-12' => [['08:30', '12:00']]]],
        ];
    }

    public function test_dem_gio_lam_viec(): void
    {
        $c = $this->calendar();
        $this->assertSame(1800, $c->between(self::vn('2026-12-14 11:45'), self::vn('2026-12-14 13:15')));
        $this->assertSame(5400, $c->between(self::vn('2026-12-14 09:00'), self::vn('2026-12-14 10:30')));
        $this->assertSame(0, $c->between(self::vn('2026-12-12 08:00'), self::vn('2026-12-13 20:00')));
    }

    public function test_lich_24_7(): void
    {
        $c = new WorkingTime(['timezone' => 'Asia/Ho_Chi_Minh', 'is_24x7' => true]);
        $this->assertSame('2026-12-12 02:00', $c->add(self::vn('2026-12-11 22:00'), 4 * 3600)->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'));
    }
}
