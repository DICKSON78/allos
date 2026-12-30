<?php

namespace App\Models;

use App\Models\Concerns\Numbered;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a client needs from support. */
class Ticket extends Model
{
    use Numbered, RecordsActivity;

    public const PREFIX = 'TIC';

    public const KINDS = ['incident', 'question', 'request'];

    public const PRIORITIES = ['urgent', 'high', 'medium', 'low'];

    public const CHANNELS = ['email', 'website', 'phone', 'whatsapp', 'visit'];

    public const STATUSES = ['new', 'open', 'waiting', 'resolved', 'closed', 'spam'];

    /** Somebody in the office has to do something. */
    public const OPEN = ['new', 'open'];

    /** The clock of the solution runs only while the ticket is open. */
    public const PAUSED = ['waiting', 'resolved', 'closed'];

    public const QUEUES = ['unassigned', 'mine', 'overdue', 'waiting', 'open', 'done', 'spam', 'all'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'paused_at' => 'datetime', 'respond_by' => 'datetime', 'resolve_by' => 'datetime', 'first_response_at' => 'datetime', 'last_message_at' => 'datetime',
            'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'rated_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class);
    }

    public function times(): HasMany
    {
        return $this->hasMany(TicketTime::class);
    }

    public function watchers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ticket_watchers');
    }

    /** Support sees everything. Others see what they were given or follow. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can('support.manage')) {
            $query->where(fn ($q) => $q->where('assignee_id', $user->id)->orWhereHas('watchers', fn ($w) => $w->whereKey($user->id)));
        }
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->whereIn('status', self::OPEN)->where(fn ($q) => $q->where('resolve_by', '<', now())->orWhere(fn ($q) => $q->whereNull('first_response_at')->where('respond_by', '<', now())));
    }

    public function scopeInQueue(Builder $query, string $queue, User $user): void
    {
        match ($queue) {
            'unassigned' => $query->whereIn('status', self::OPEN)->whereNull('assignee_id'),
            'mine' => $query->whereIn('status', [...self::OPEN, 'waiting'])->where('assignee_id', $user->id),
            'overdue' => $query->overdue(),
            'waiting' => $query->where('status', 'waiting'),
            'open' => $query->whereIn('status', [...self::OPEN, 'waiting']),
            'done' => $query->whereIn('status', ['resolved', 'closed'])->whereNull('merged_into_id'),
            'spam' => $query->where('status', 'spam'),
            default => $query->where('status', '!=', 'spam')->whereNull('merged_into_id'),
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** What the clock shows: the next promise, whether it is late, and how it ended. */
    public function clock(): array
    {
        $response = $this->first_response_at === null && $this->isOpen();
        $by = $response ? $this->respond_by : $this->resolve_by;

        return [
            'respond_by' => $this->respond_by?->toIso8601String(), 'resolve_by' => $this->resolve_by?->toIso8601String(),
            'next' => match (true) {
                ! $this->isOpen() => null,
                $response && $this->respond_by->lte($this->resolve_by) => 'answer',
                default => 'solution',
            },
            'by' => $this->isOpen() ? $by?->toIso8601String() : null,
            'late' => $this->isOpen() && ($this->resolve_by->isPast() || ($response && $this->respond_by->isPast())),
            'soon' => $this->isOpen() && ($response ? $this->respond_alert : $this->resolve_alert) === 1,
            'answered_in_time' => $this->answeredInTime(), 'solved_in_time' => $this->solvedInTime(),
        ];
    }

    /** Null while it is not decided yet. */
    public function answeredInTime(): ?bool
    {
        return $this->first_response_at ? $this->first_response_at->lte($this->respond_by) : ($this->respond_by?->isPast() ? false : null);
    }

    public function solvedInTime(): ?bool
    {
        return $this->resolved_at ? $this->resolved_at->lte($this->resolve_by) : ($this->isOpen() && $this->resolve_by?->isPast() ? false : null);
    }

    public function url(): string
    {
        return "/office/support/{$this->id}";
    }

    public function publicUrl(): string
    {
        return url("/ticket/{$this->token}");
    }
}
