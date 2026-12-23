<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Meeting extends Model
{
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** People from outside. The reception expects them. */
    public function guests(): HasMany
    {
        return $this->hasMany(Visitor::class);
    }

    public function interview(): HasOne
    {
        return $this->hasOne(Interview::class);
    }

    /** Interviews have their own page, where they are changed too. */
    public function url(): string
    {
        $interview = $this->interview()->value('id');

        return $interview ? "/office/interviews/{$interview}" : "/office/meetings/{$this->id}";
    }

    /** Meetings are private to the people in them. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where('organizer_id', $user->id)->orWhereHas('attendees', fn ($a) => $a->whereKey($user->id)));
    }
}
