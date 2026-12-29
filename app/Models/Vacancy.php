<?php

namespace App\Models;

use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vacancy extends Model
{
    use Publishable;

    public const QUESTIONS = ['short', 'long', 'yes_no', 'choice'];

    public const TYPES = ['full_time', 'part_time', 'contract', 'internship'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'closes_on' => 'date:Y-m-d', 'closed_at' => 'datetime', 'criteria' => 'array', 'questions' => 'array', 'alerted_at' => 'datetime'];
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return list<string> What interviewers give points for. */
    public function criteria(): array
    {
        return $this->criteria ?: config('office.recruitment.criteria');
    }

    public function isOpen(): bool
    {
        return $this->published_at?->isPast() && ! $this->closed_at && (! $this->closes_on || $this->closes_on->endOfDay()->isFuture());
    }

    /** Published and still accepting applications, the closing day included. */
    public function scopeOpen(Builder $query): void
    {
        $query->published()->whereNull('closed_at')->where(fn ($q) => $q->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()));
    }

    public function displayStatus(): string
    {
        return match (true) {
            $this->closed_at !== null => 'closed',
            ! $this->published_at => 'draft',
            $this->isOpen() => 'published',
            default => 'choosing', // the last day to apply has passed
        };
    }
}
