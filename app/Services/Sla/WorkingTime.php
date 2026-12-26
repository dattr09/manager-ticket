<?php

namespace App\Services\Sla;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Cộng và đếm thời gian theo lịch làm việc. Không đọc cơ sở dữ liệu, nhận bản chụp lịch:
 * ['timezone' => ..., 'is_24x7' => bool, 'weekly' => [1 => [['08:30','12:00'], ...]], 'exceptions' => ['2026-12-25' => null | [[...]]]].
 */
final class WorkingTime
{
    private const MAX_DAYS = 1500;

    public function __construct(private readonly array $calendar) {}

    public function add(CarbonInterface $from, int $seconds): CarbonImmutable
    {
        $cursor = CarbonImmutable::instance($from)->utc();
        if ($this->calendar['is_24x7'] ?? false) {
            return $cursor->addSeconds($seconds);
        }
        $day = $this->localDay($cursor);
        for ($i = 0; $i < self::MAX_DAYS; $i++, $day = $day->addDay()) {
            foreach ($this->segments($day) as [$start, $end]) {
                $begin = $start->max($cursor);
                if ($begin->gte($end)) {
                    continue;
                }
                $available = $end->getTimestamp() - $begin->getTimestamp();
                if ($seconds <= $available) {
                    return $begin->addSeconds($seconds);
                }
                $seconds -= $available;
            }
        }
        throw new RuntimeException('Lịch làm việc không có đủ giờ để tính hạn.');
    }

    /** Số giây làm việc trong khoảng [from, to). */
    public function between(CarbonInterface $from, CarbonInterface $to): int
    {
        $from = CarbonImmutable::instance($from)->utc();
        $to = CarbonImmutable::instance($to)->utc();
        if ($to->lte($from)) {
            return 0;
        }
        if ($this->calendar['is_24x7'] ?? false) {
            return $to->getTimestamp() - $from->getTimestamp();
        }
        $total = 0;
        for ($day = $this->localDay($from); $day->lt($to); $day = $day->addDay()) {
            foreach ($this->segments($day) as [$start, $end]) {
                $total += max(0, $end->min($to)->getTimestamp() - $start->max($from)->getTimestamp());
            }
        }

        return $total;
    }

    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> */
    private function segments(CarbonImmutable $day): array
    {
        $date = $day->format('Y-m-d');
        $exceptions = $this->calendar['exceptions'] ?? [];
        $hours = array_key_exists($date, $exceptions) ? ($exceptions[$date] ?? []) : ($this->calendar['weekly'][$day->isoWeekday()] ?? []);

        return array_map(fn ($pair) => [
            CarbonImmutable::parse("$date {$pair[0]}", $this->calendar['timezone'])->utc(),
            CarbonImmutable::parse("$date {$pair[1]}", $this->calendar['timezone'])->utc(),
        ], $hours);
    }

    private function localDay(CarbonImmutable $at): CarbonImmutable
    {
        return $at->setTimezone($this->calendar['timezone'])->startOfDay();
    }
}
