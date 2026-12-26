<?php

namespace App\Enums;

enum TicketStatus: string
{
    case New = 'NEW';
    case Assigned = 'ASSIGNED';
    case Accepted = 'ACCEPTED';
    case InProgress = 'IN_PROGRESS';
    case Waiting = 'WAITING';
    case Testing = 'TESTING';
    case ReadyToReply = 'READY_TO_REPLY';
    case Resolved = 'RESOLVED';
    case Closed = 'CLOSED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Mới',
            self::Assigned => 'Chờ nhận',
            self::Accepted => 'Đã nhận',
            self::InProgress => 'Đang xử lý',
            self::Waiting => 'Đang chờ',
            self::Testing => 'Đang kiểm thử',
            self::ReadyToReply => 'Chờ Support phản hồi',
            self::Resolved => 'Chờ khách xác nhận',
            self::Closed => 'Đã đóng',
            self::Cancelled => 'Đã hủy',
        };
    }

    /** Tên lớp màu trong app.css. */
    public function tone(): string
    {
        return match ($this) {
            self::New, self::Assigned => 'new',
            self::Accepted, self::InProgress => 'active',
            self::Waiting => 'wait',
            self::Testing, self::ReadyToReply => 'check',
            self::Resolved, self::Closed => 'done',
            self::Cancelled => 'off',
        };
    }

    /** @return list<self> Các bước đang mở trước khi báo kết quả. */
    public static function working(): array
    {
        return [self::New, self::Assigned, self::Accepted, self::InProgress, self::Waiting, self::Testing, self::ReadyToReply];
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return array_map(fn (self $s) => $s->value, [...self::working(), self::Resolved]);
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Closed, self::Cancelled], true);
    }
}
