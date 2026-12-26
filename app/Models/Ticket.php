<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ticket extends BaseModel
{
    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'details' => 'array',
            'is_urgent' => 'boolean',
            'delivery_failed' => 'boolean',
            'received_at' => 'immutable_datetime',
            'urgent_at' => 'immutable_datetime',
            'next_action_at' => 'immutable_datetime',
            'first_response_at' => 'immutable_datetime',
            'requested_due_at' => 'immutable_datetime',
            'committed_due_at' => 'immutable_datetime',
            'first_response_due_at' => 'immutable_datetime',
            'resolution_due_at' => 'immutable_datetime',
            'eta_due_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * Phạm vi được xem. Mặc định từ chối, chỉ mở theo khách được cấp, việc đang giao,
     * việc cần kiểm, đầu mối Support, trưởng nhóm của nhóm đang giữ hoặc người phối hợp.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->allows('tickets.view')) {
            return $query->whereRaw('1 = 0');
        }
        $customerIds = $user->customerIds();
        if ($customerIds === null) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->whereIn('tickets.customer_id', $customerIds)
            ->orWhere('tickets.assignee_id', $user->id)
            ->orWhere('tickets.reviewer_id', $user->id)
            ->orWhere('tickets.support_owner_id', $user->id)
            ->when($user->ledTeamIds(), fn ($w, $teams) => $w->orWhereIn('tickets.team_id', $teams))
            ->orWhereIn('tickets.id', TicketParticipant::where('user_id', $user->id)
                ->where(fn ($p) => $p->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->select('ticket_id')));
    }

    /** Phạm vi số liệu báo cáo: theo khách được cấp hoặc nhóm đang quản lý, không mở nội dung ticket. */
    public function scopeReportableTo(Builder $query, User $user): Builder
    {
        $ids = $user->customerIds();

        return $ids === null ? $query : $query->where(fn ($q) => $q->whereIn('tickets.customer_id', $ids)->orWhereIn('tickets.team_id', $user->ledTeamIds()));
    }

    public function isVisibleTo(User $user): bool
    {
        return static::whereKey($this->id)->visibleTo($user)->exists();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('tickets.status', TicketStatus::openValues());
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function supportOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'support_owner_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(TicketCycle::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(Assignment::class)->whereNull('ended_at');
    }

    public function waitingPeriods(): HasMany
    {
        return $this->hasMany(WaitingPeriod::class);
    }

    public function openWaiting(): HasOne
    {
        return $this->hasOne(WaitingPeriod::class)->whereNull('ended_at');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TicketItem::class)->orderBy('position');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'ticket_tags');
    }

    public function links(): HasMany
    {
        return $this->hasMany(TicketLink::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class);
    }

    public function messages(): BelongsToMany
    {
        return $this->belongsToMany(Message::class, 'ticket_messages')->withPivot('id', 'purpose', 'cycle_no', 'handled_at');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(InternalNote::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function workLogs(): HasMany
    {
        return $this->hasMany(WorkLog::class);
    }

    public function slaTargets(): HasMany
    {
        return $this->hasMany(SlaTarget::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ChangeRecord::class);
    }

    public function handoffs(): HasMany
    {
        return $this->hasMany(TestHandoff::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TicketParticipant::class);
    }

    public function relationsOut(): HasMany
    {
        return $this->hasMany(TicketRelation::class, 'source_ticket_id');
    }

    public function relationsIn(): HasMany
    {
        return $this->hasMany(TicketRelation::class, 'target_ticket_id');
    }

    /** Hạn gần nhất để sắp xếp và cảnh báo trên danh sách. */
    public function nearestDue(): ?\Carbon\CarbonImmutable
    {
        return collect([
            $this->next_action_at,
            $this->first_response_at ? null : $this->first_response_due_at,
            $this->resolved_at ? null : $this->resolution_due_at,
            $this->resolved_at ? null : $this->committed_due_at,
        ])->filter()->sort()->first();
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && ($due = $this->nearestDue()) && $due->isPast();
    }

    public function unhandledMessages(): BelongsToMany
    {
        return $this->messages()->where('messages.direction', 'in')->wherePivotNull('handled_at');
    }
}
