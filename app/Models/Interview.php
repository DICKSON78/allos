<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** When, where and with whom is in the meeting. The attendees are the interviewers. */
class Interview extends Model
{
    public const ANSWERS = ['yes', 'other_time', 'no'];

    public const KINDS = ['in_person', 'video', 'phone', 'practical_test'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    /** Where the candidate has to be. */
    public function place(): string
    {
        $m = $this->meeting;

        return match ($this->kind) {
            'phone' => "We will call you on {$this->application->phone}.",
            'video' => 'Online'.($m->link ? ": {$m->link}" : ''),
            default => 'Place: '.($m->room ? $m->room->name.', ' : '').str_replace("\n", ' ', (string) Setting::company()['address']),
        };
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function scorecards(): HasMany
    {
        return $this->hasMany(Scorecard::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->when(! $user->can('careers.manage'), fn ($q) => $q->whereHas('meeting.attendees', fn ($a) => $a->whereKey($user->id)));
    }

    /** Interviews that have started and still wait for the points of this person. */
    public function scopeWaitingFor(Builder $query, User $user): void
    {
        $query->where('status', '!=', 'no_show')->whereHas('application', fn ($q) => $q->open())
            ->whereHas('meeting', fn ($q) => $q->where('starts_at', '<=', now())->whereHas('attendees', fn ($a) => $a->whereKey($user->id)))
            ->whereDoesntHave('scorecards', fn ($q) => $q->where('user_id', $user->id));
    }

    public function hasInterviewer(User $user): bool
    {
        return $this->meeting->attendees->contains($user);
    }

    /**
     * Interviewers see the points of the others only after giving their own, so nobody is influenced.
     *
     * @return Collection<int, Scorecard>
     */
    public function cardsFor(User $user): Collection
    {
        $own = $this->scorecards->where('user_id', $user->id);

        return $this->status !== 'no_show' && $own->isEmpty() && $this->hasInterviewer($user) ? $own : $this->scorecards;
    }
}
