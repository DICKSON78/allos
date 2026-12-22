<?php

namespace App\Models;

use App\Models\Concerns\Publishable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vacancy extends Model
{
    use Publishable;

    public const TYPES = ['full_time', 'part_time', 'contract', 'internship'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'closes_on' => 'date:Y-m-d'];
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function isOpen(): bool
    {
        return $this->published_at?->isPast() && (! $this->closes_on || $this->closes_on->endOfDay()->isFuture());
    }

    /** Published and still accepting applications, the closing day included. */
    public function scopeOpen(Builder $query): void
    {
        $query->published()->where(fn ($q) => $q->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()));
    }
}
