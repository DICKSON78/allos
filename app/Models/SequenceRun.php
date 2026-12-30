<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person on the way through a sequence. */
class SequenceRun extends Model
{
    /** Why it can stop before the end. */
    public const REASONS = ['answered', 'unsubscribed', 'converted', 'lost', 'closed', 'bounced', 'failed', 'by_hand', 'removed'];

    protected function casts(): array
    {
        return ['next_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function sequence(): BelongsTo
    {
        return $this->belongsTo(Sequence::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('sequence_runs.status', 'active');
    }
}
