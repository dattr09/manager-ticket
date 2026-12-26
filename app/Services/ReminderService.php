<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Assignment;
use App\Models\Message;
use App\Models\Service;
use App\Models\SlaTarget;
use App\Models\Ticket;
use App\Models\WorkLog;
use App\Services\Sla\SlaService;
use Illuminate\Support\Facades\DB;

/** Quét mốc hạn mỗi phút. Chạy lại hay chạy bù đều an toàn vì mỗi thông báo có khóa riêng theo mốc. */
class ReminderService
{
    public function __construct(private readonly SlaService $sla, private readonly Notifier $notifier) {}

    public function run(): int
    {
        return $this->sla() + $this->nextActions() + $this->unaccepted() + $this->inbox() + $this->longTimers() + $this->expiringServices();
    }

    private function sla(): int
    {
        $sent = 0;
        foreach (SlaTarget::with('ticket')->whereIn('state', ['running', 'paused'])->lazyById(200) as $target) {
            $ticket = $target->ticket;
            DB::transaction(function () use ($target, $ticket) {
                Ticket::whereKey($ticket->id)->lockForUpdate()->first();
                $this->sla->refresh($target->refresh());
            });
            if ($target->state !== 'running' || ! $ticket->status->isOpen()) {
                continue;
            }
            $progress = $this->sla->progress($target);
            // Chỉ báo ngưỡng cao nhất đã qua, để lần chạy bù không phát dồn ba thông báo.
            $threshold = collect(config('ticketing.reminders.sla_thresholds'))->filter(fn ($t) => $progress['percent'] >= $t)->max();
            if (! $threshold) {
                continue;
            }
            $to = [$ticket->assignee_id, $ticket->support_owner_id];
            if ($threshold >= 90 || ! $ticket->assignee_id || $ticket->status === TicketStatus::Assigned) {
                $to = [...$to, ...$this->notifier->leadIds($ticket)];
            }
            $name = label('sla_types', $target->type);
            $title = $threshold >= 100 ? "[QUÁ HẠN] {$ticket->code} · $name" : "{$ticket->code} đã dùng {$progress['percent']}% thời gian · $name";
            $sent += $this->notifier->send($to, 'sla', $title, "{$ticket->priority} · Hạn ".vn($target->due_at).' · '.($progress['remaining'] >= 0 ? 'Còn ' : 'Trễ ').hms(abs($progress['remaining'])).'. '.($ticket->next_action ?? ''), $ticket, null, "sla:{$target->id}:{$target->cycle_no}:$threshold");
        }

        return $sent;
    }

    private function nextActions(): int
    {
        $sent = 0;
        foreach (Ticket::open()->where('next_action_at', '<=', now())->lazyById(200) as $ticket) {
            $title = $ticket->status === TicketStatus::Waiting ? "{$ticket->code}: đến hẹn kiểm tra việc đang chờ" : "{$ticket->code}: đến hẹn “{$ticket->next_action}”";
            $sent += $this->notifier->send([$ticket->support_owner_id, $ticket->assignee_id], 'next_action', $title, $ticket->subject, $ticket, null, "next:{$ticket->id}:{$ticket->next_action_at->getTimestamp()}");
        }

        return $sent;
    }

    private function unaccepted(): int
    {
        $sent = 0;
        foreach (Assignment::with('ticket', 'assignee')->whereNull('ended_at')->whereNull('accepted_at')->where('accept_due_at', '<=', now())->lazyById(200) as $assignment) {
            $sent += $this->notifier->send([$assignment->ticket->support_owner_id, ...$this->notifier->leadIds($assignment->ticket)], 'unaccepted', "{$assignment->ticket->code}: {$assignment->assignee->name} chưa nhận việc", $assignment->ticket->subject, $assignment->ticket, null, "unaccepted:{$assignment->id}");
        }

        return $sent;
    }

    private function inbox(): int
    {
        $sent = 0;
        foreach (Message::where('direction', 'in')->whereIn('state', ['unprocessed', 'needs_review'])->where('remind_at', '<=', now())->lazyById(200) as $message) {
            $sent += $this->notifier->send([$message->holder_id], 'inbox', 'Thư chờ xử lý: '.$message->subject, 'Nhận lúc '.vn($message->received_at), null, route('inbox.show', $message, false), "inbox:{$message->id}:{$message->remind_at->getTimestamp()}");
        }

        return $sent;
    }

    private function longTimers(): int
    {
        $sent = 0;
        $hours = config('ticketing.reminders.long_timer_hours');
        foreach (WorkLog::with('ticket')->whereNull('ended_at')->whereNull('voided_at')->where('started_at', '<=', now()->subHours($hours))->lazyById(200) as $log) {
            $sent += $this->notifier->send([$log->user_id], 'long_timer', "Bộ đếm ở {$log->ticket->code} đã chạy hơn $hours giờ", 'Hãy dừng và điều chỉnh nếu bạn quên tắt.', $log->ticket, null, "timer:{$log->id}");
        }

        return $sent;
    }

    private function expiringServices(): int
    {
        $sent = 0;
        $today = vn(now(), 'Y-m-d');
        foreach (Service::with('website.customer', 'website.domains')->where('is_active', true)->whereBetween('ends_on', [$today, now()->addDays(config('ticketing.reminders.service_expiry_days'))->toDateString()])->lazyById(200) as $service) {
            $sent += $this->notifier->send([$service->website->customer->support_owner_id], 'service_expiry', label('service_kinds', $service->kind)." của {$service->website->domain} hết hạn {$service->ends_on->format('d/m/Y')}", null, null, route('websites.show', $service->website_id, false), "service:{$service->id}:{$service->ends_on->format('Ymd')}");
        }

        return $sent;
    }
}
