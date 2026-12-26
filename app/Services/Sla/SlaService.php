<?php

namespace App\Services\Sla;

use App\Models\SlaPolicy;
use App\Models\SlaTarget;
use App\Models\Ticket;
use App\Models\WaitingPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Mọi phép tính hạn đi qua đây để giao diện, nhắc việc và báo cáo cùng một quy tắc. */
class SlaService
{
    /** Ưu tiên chính sách theo dịch vụ, rồi khách, sau cùng là chính sách nội bộ đã duyệt. */
    public function resolvePolicy(Ticket $ticket): ?SlaPolicy
    {
        $candidates = [$ticket->service?->sla_policy_id, $ticket->customer?->sla_policy_id];
        foreach (array_filter($candidates) as $id) {
            $policy = SlaPolicy::with('calendar.exceptions')->where('is_active', true)->whereNotNull('approved_at')->find($id);
            if ($policy) {
                return $policy;
            }
        }

        return SlaPolicy::with('calendar.exceptions')->where('is_active', true)->where('is_default', true)->whereNotNull('approved_at')->orderByDesc('version')->first();
    }

    /** Mở mục tiêu cho vòng hiện tại. Vòng 1 tính từ giờ nhận thư, vòng sau tính từ lúc mở lại. */
    public function open(Ticket $ticket, CarbonInterface $start): void
    {
        $policy = $this->resolvePolicy($ticket);
        if (! $policy || ($ticket->cycle_no > 1 && ! $policy->restart_on_reopen)) {
            $this->syncTicket($ticket);

            return;
        }
        $snapshot = $this->snapshot($policy);
        foreach (['first_response', 'resolution', 'eta'] as $type) {
            $seconds = $snapshot['targets'][$ticket->priority][$type] ?? null;
            if (! $seconds || ($type === 'first_response' && $ticket->cycle_no > 1)) {
                continue;
            }
            $target = SlaTarget::firstOrNew(['ticket_id' => $ticket->id, 'cycle_no' => $ticket->cycle_no, 'type' => $type]);
            if ($target->exists) {
                continue;
            }
            $target->fill([
                'policy_id' => $policy->id,
                'snapshot' => $snapshot,
                'priority' => $ticket->priority,
                'started_at' => $start,
                'duration_seconds' => $seconds,
                'due_at' => $this->calculator($snapshot)->add($start, $seconds),
            ]);
            $this->refresh($target);
            if ($type === 'first_response' && $ticket->first_response_at) {
                $this->markMet($target, $ticket->first_response_at);
            }
        }
        $this->syncTicket($ticket);
    }

    public function snapshot(SlaPolicy $policy): array
    {
        $calendar = $policy->calendar;

        return [
            'policy' => $policy->name,
            'version' => $policy->version,
            'targets' => $policy->targets,
            'pause_reasons' => $policy->pause_reasons,
            'calendar' => [
                'timezone' => $calendar->timezone,
                'is_24x7' => $calendar->is_24x7,
                'weekly' => $calendar->weekly_hours,
                'exceptions' => $calendar->exceptions->mapWithKeys(fn ($e) => [$e->date->format('Y-m-d') => $e->hours])->all(),
            ],
        ];
    }

    public function calculator(array $snapshot): WorkingTime
    {
        return new WorkingTime($snapshot['calendar']);
    }

    /** Tính lại hạn từ mốc bắt đầu gốc và các khoảng chờ được phép. Không bao giờ đặt lại đồng hồ. */
    public function refresh(SlaTarget $target, ?CarbonInterface $now = null): SlaTarget
    {
        if (in_array($target->state, ['met', 'cancelled'], true)) {
            return $target;
        }
        $now = CarbonImmutable::instance($now ?? now());
        $calc = $this->calculator($target->snapshot);
        $allowed = $target->snapshot['pause_reasons'][$target->type] ?? [];
        $due = $calc->add($target->started_at, $target->duration_seconds);
        $paused = false;

        $periods = $allowed ? WaitingPeriod::where('ticket_id', $target->ticket_id)->where('cycle_no', $target->cycle_no)
            ->whereIn('reason', $allowed)->orderBy('started_at')->get() : collect();
        $cursor = $target->started_at;
        foreach ($periods as $period) {
            $from = $period->started_at->max($cursor);
            $to = ($period->ended_at ?? $now)->max($from);
            // Khoảng chờ bắt đầu sau khi đã trễ không xóa được vi phạm.
            if ($from->gte($due)) {
                break;
            }
            $lost = $calc->between($from, $to);
            $due = $lost > 0 ? $calc->add($due, $lost) : $due;
            $cursor = $to;
            $paused = $period->ended_at === null;
        }

        $target->due_at = $due;
        $target->state = $paused ? 'paused' : 'running';
        if (! $paused && ! $target->breached_at && $now->gt($due)) {
            $target->breached_at = $due;
        }
        $target->save();

        return $target;
    }

    public function refreshTicket(Ticket $ticket): void
    {
        foreach ($ticket->slaTargets()->whereIn('state', ['running', 'paused'])->get() as $target) {
            $this->refresh($target);
        }
        $this->syncTicket($ticket);
    }

    public function meet(Ticket $ticket, string $type, CarbonInterface $at): void
    {
        $target = $ticket->slaTargets()->where('type', $type)->where('cycle_no', $ticket->cycle_no)->first();
        if ($target && $target->state !== 'cancelled' && ! $target->met_at) {
            $this->refresh($target, $at);
            $this->markMet($target, $at);
        }
        $this->syncTicket($ticket);
    }

    /** Thư kết quả bị trả lại: tiếp tục theo dõi hạn xử lý từ mốc gốc. */
    public function unmeet(Ticket $ticket, string $type): void
    {
        $target = $ticket->slaTargets()->where('type', $type)->where('cycle_no', $ticket->cycle_no)->where('state', 'met')->first();
        if ($target) {
            $target->fill(['state' => 'running', 'met_at' => null]);
            $this->refresh($target);
        }
        $this->syncTicket($ticket);
    }

    /** Đổi ưu tiên: đổi thời lượng, giữ mốc bắt đầu và vi phạm đã có. @return array<string, array{old: ?string, new: ?string}> */
    public function changePriority(Ticket $ticket): array
    {
        $changes = [];
        foreach ($ticket->slaTargets()->whereIn('state', ['running', 'paused'])->get() as $target) {
            $seconds = $target->snapshot['targets'][$ticket->priority][$target->type] ?? null;
            if (! $seconds) {
                continue;
            }
            $old = $target->due_at;
            $target->fill(['priority' => $ticket->priority, 'duration_seconds' => $seconds]);
            $this->refresh($target);
            $changes[$target->type] = ['old' => vn($old), 'new' => vn($target->due_at)];
        }
        $this->syncTicket($ticket);

        return $changes;
    }

    public function cancel(Ticket $ticket): void
    {
        foreach ($ticket->slaTargets()->whereIn('state', ['running', 'paused'])->get() as $target) {
            $this->refresh($target)->update(['state' => 'cancelled']);
        }
        $this->syncTicket($ticket);
    }

    /** @return array{elapsed: int, remaining: int, percent: int} Tính theo giờ làm việc, đã trừ khoảng chờ được phép. */
    public function progress(SlaTarget $target, ?CarbonInterface $now = null): array
    {
        $now = $target->met_at ?? $now ?? now();
        $calc = $this->calculator($target->snapshot);
        $remaining = $now->lte($target->due_at) ? $calc->between($now, $target->due_at) : -$calc->between($target->due_at, $now);
        $elapsed = $target->duration_seconds - $remaining;

        return ['elapsed' => $elapsed, 'remaining' => $remaining, 'percent' => (int) floor($elapsed * 100 / max(1, $target->duration_seconds))];
    }

    private function markMet(SlaTarget $target, CarbonInterface $at): void
    {
        $target->update(['met_at' => $at, 'state' => 'met', 'breached_at' => $target->breached_at ?? ($at->gt($target->due_at) ? $target->due_at : null)]);
    }

    /** Hai hạn trên ticket là bản sao để lọc nhanh. */
    private function syncTicket(Ticket $ticket): void
    {
        $targets = $ticket->slaTargets()->where('cycle_no', $ticket->cycle_no)->get()->keyBy('type');
        $ticket->first_response_due_at = $ticket->slaTargets()->where('type', 'first_response')->value('due_at');
        $ticket->resolution_due_at = $targets->get('resolution')?->due_at;
        $ticket->eta_due_at = $targets->get('eta')?->due_at;
        $ticket->save();
    }
}
