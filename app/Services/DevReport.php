<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Ticket;
use Illuminate\Support\Collection;

/** Soạn tin tổng hợp gửi dev theo từng mảng, mỗi dòng là một khách và một người làm. */
class DevReport
{
    public const GREETING = 'Dear all, em gửi report task support đến ngày {ngày}.';

    /** @return Collection<int, Ticket> */
    public function tickets(): Collection
    {
        return Ticket::with(['customer', 'group'])->whereIn('status', config('ticketing.report_statuses'))->get()
            ->sortBy([fn ($a, $b) => $this->order($a) <=> $this->order($b)])->values();
    }

    public function heading(Ticket $ticket): string
    {
        return $ticket->group ? "{$ticket->group->code}. {$ticket->group->name}" : 'Chưa chọn mảng';
    }

    /** @param Collection<int, Ticket> $tickets đã sắp theo tickets() */
    public function text(Collection $tickets): string
    {
        $blocks = [str_replace('{ngày}', vn(now(), 'd/m/Y'), Setting::read('report_greeting') ?: self::GREETING)];
        foreach ($tickets->groupBy(fn (Ticket $t) => $this->heading($t)) as $heading => $group) {
            $lines = [$heading.':'];
            $rows = $group->groupBy(fn (Ticket $t) => $t->customer_id.'|'.mb_strtolower((string) $t->assignee))->values();
            foreach ($rows as $index => $row) {
                $lines[] = ($index + 1).'/'.$this->line($row);
            }
            $blocks[] = implode("\n", $lines);
        }

        return implode("\n\n", $blocks);
    }

    /** @param Collection<int, Ticket> $row các ý cùng khách, cùng người làm */
    private function line(Collection $row): string
    {
        $first = $row->first();
        $notes = $row->map(fn (Ticket $t) => $t->report_note ?: ($t->status === 'waiting' ? 'Đang chờ' : null))->filter()->unique();

        return collect([
            $first->customer->name,
            $first->customer->shareUrl(),
            $first->assignee,
            $row->pluck('deadline')->filter()->min()?->format('d/m'),
            'ý '.$row->pluck('number')->join(','),
        ])->filter()->join(' - ').($notes->isEmpty() ? '' : ' ('.$notes->join('; ').')');
    }

    private function order(Ticket $t): array
    {
        return [$t->group ? 0 : 1, $t->group?->code, mb_strtolower($t->customer->name), $t->customer_id, mb_strtolower((string) $t->assignee), $t->number];
    }
}
