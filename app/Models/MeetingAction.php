<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something that was agreed in a meeting: who does it, and by when. */
class MeetingAction extends Model
{
    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'done_at' => 'datetime'];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('done_at')->where(fn ($q) => $q->whereNull('task_id')->orWhereHas('task', fn ($t) => $t->where('status', '!=', 'done')));
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return [
            ...$this->only('id', 'title', 'user_id', 'user'), 'due_on' => $this->due_on?->toDateString(), 'done' => $this->done_at !== null || $this->task?->status === 'done',
            'task_id' => $this->task_id, 'meeting' => $this->relationLoaded('meeting') ? $this->meeting->only('id', 'title') : null,
        ];
    }
}
