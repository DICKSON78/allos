<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A basic salary that applies from a given month, once somebody else has approved it. */
class SalaryRevision extends Model
{
    protected function casts(): array
    {
        return ['effective_on' => 'date:Y-m-d', 'decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Newest first: the first one of a user is what applies in that month. */
    public function scopeInForce(Builder $query, string $month): void
    {
        $query->where('status', 'approved')->whereDate('effective_on', '<=', $month)->orderByDesc('effective_on')->orderByDesc('id');
    }
}
