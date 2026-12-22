<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    use HasAttachments, RecordsActivity;

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'is_template' => 'boolean', 'notify_chat' => 'boolean'];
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
        return $this->belongsToMany(User::class)->withPivot('role');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class);
    }

    public function labels(): HasMany
    {
        return $this->hasMany(Label::class);
    }

    public function risks(): HasMany
    {
        return $this->hasMany(ProjectRisk::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function timeLogs(): HasManyThrough
    {
        return $this->hasManyThrough(TimeLog::class, Task::class);
    }

    /** Writes news about the work in the project's channel, when the project wants that. */
    public function tellChat(string $text): void
    {
        if ($this->notify_chat && $this->channel && ! $this->channel->archived_at && auth()->user()) {
            $this->channel->post(auth()->user(), $text);
        }
    }

    public const HEALTH = ['on_track', 'at_risk', 'off_track'];

    /** What a member may do: lead manages, member works, viewer only reads. */
    public const ROLES = ['lead', 'member', 'viewer'];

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
