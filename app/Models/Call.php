<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A voice or video call in a channel. Sound and picture go straight between the browsers. */
class Call extends Model
{
    /** Each browser sends its picture to every other one, so more people than this gets too heavy. */
    public const MOST = 8;

    protected function casts(): array
    {
        return ['ended_at' => 'datetime'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function message(): HasOne
    {
        return $this->hasOne(Message::class);
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('joined_at', 'seen_at', 'left_at');
    }

    /** People who are in the call now. A browser that stopped answering no longer counts. */
    public function present(): BelongsToMany
    {
        return $this->people()->wherePivotNull('left_at')->wherePivot('seen_at', '>', now()->subSeconds(90));
    }
}
