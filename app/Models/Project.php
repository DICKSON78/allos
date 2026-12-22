<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    use RecordsActivity;

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public const STATUSES = ['planning', 'active', 'on_hold', 'completed', 'archived'];

    public function channel(): HasOne
    {
        return $this->hasOne(Channel::class);
    }

    /** Projects the user may open. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can('projects.view-all')) {
            $query->whereHas('members', fn ($q) => $q->whereKey($user->id));
        }
    }
}
