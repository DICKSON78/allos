<?php

namespace App\Models;

use App\Events\ChannelActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Channel extends Model
{
    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('last_read_id', 'notify', 'muted')->withTimestamps();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }

    /** Posts a plain message for somebody from another part of the office. */
    public function post(User $from, string $body): Message
    {
        $message = $this->messages()->create(['user_id' => $from->id, 'body' => mb_substr($body, 0, 8000)]);
        DB::afterCommit(fn () => broadcast(new ChannelActivity($message, 'created', DB::table('channel_user')->where('channel_id', $this->id)->pluck('user_id')->all())));

        return $message;
    }

    /** Public channels plus everything the user belongs to. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q
            ->where('type', 'public')
            ->orWhereHas('members', fn ($m) => $m->whereKey($user->id)));
    }
}
