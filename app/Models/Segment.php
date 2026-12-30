<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A saved question about leads, clients or deals. The answer is always of today. */
class Segment extends Model
{
    protected function casts(): array
    {
        return ['rules' => 'array'];
    }

    public function scopeFor(Builder $query, User $user, string $on): void
    {
        $query->where('on', $on)->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id))->orderBy('name');
    }
}
