<?php

namespace App\Models;

use App\Http\Controllers\Office\AttachmentController;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Meeting extends Model
{
    use HasAttachments;

    protected static function booted(): void
    {
        static::deleting(function (Meeting $meeting) {
            // Guests who did not come yet are no longer expected. Those who came stay in the visitor book.
            $meeting->guests()->whereNull('checked_in_at')->delete();
            AttachmentController::purge($meeting);
        });
    }

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'minutes_sent_at' => 'datetime'];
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
        return $this->belongsToMany(User::class)->withPivot('answer', 'note', 'attended');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(MeetingAction::class);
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
