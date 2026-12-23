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
use Illuminate\Support\Carbon;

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

    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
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

    /** Days without a finished or moved task before the work counts as standing still. */
    public const QUIET_DAYS = 7;

    /** The numbers that pace() needs. */
    public function scopeWithPace(Builder $query): void
    {
        $query->withCount([
            'tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done'),
            'tasks as late_count' => fn ($q) => $q->where('status', '!=', 'done')->whereDate('due_on', '<', today()),
            'tasks as week_count' => fn ($q) => $q->where('status', 'done')->where('completed_at', '>=', now()->subWeek()),
        ])->withMax('tasks as finished_at', 'completed_at')
            ->withMax(['activities as moved_at' => fn ($q) => $q->where('description', 'like', 'moved %')], 'created_at');
    }

    /**
     * Whether the work moves, worked out from the ticked tasks and not from what somebody reports.
     *
     * @return array{state: string|null, reason: string|null, done: int, all: int, late: int, week: int, expected: int|null, last: string|null}
     */
    public function pace(): array
    {
        $all = $this->tasks_count;
        $done = $this->done_count;
        $last = collect([$this->finished_at, $this->moved_at])->filter()->max();
        // The share of the planned time that is over is the share of the work to expect.
        $expected = $this->starts_on && $this->due_on
            ? (int) round(100 * min(1, max(0, $this->starts_on->diffInDays(today()) / max(1, $this->starts_on->diffInDays($this->due_on))))) : null;
        $share = $all ? 100 * $done / $all : 0;
        $quiet = (int) max(Carbon::parse($last ?? $this->created_at), $this->starts_on ?? $this->created_at)->diffInDays(now());

        [$state, $reason] = match (true) {
            $this->status !== 'active' || $all === 0 => [null, null],
            $done === $all => ['finished', 'Every task is done.'],
            $quiet >= self::QUIET_DAYS => ['not_moving', "No task has moved for {$quiet} days."],
            $this->late_count * 10 >= $all => ['behind', $this->late_count === 1 ? '1 task is past its date.' : "{$this->late_count} tasks are past their date."],
            $expected !== null && $expected - $share > 15 => ['behind', "{$expected}% of the time is over, but only ".round($share).'% of the tasks are done.'],
            default => ['moving', $this->week_count === 1 ? '1 task finished in the last 7 days.' : "{$this->week_count} tasks finished in the last 7 days."],
        };

        return ['state' => $state, 'reason' => $reason, 'done' => $done, 'all' => $all, 'late' => $this->late_count, 'week' => $this->week_count, 'expected' => $expected, 'last' => $last ? Carbon::parse($last)->toISOString() : null];
    }

    /** Projects the user may open. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->can('projects.view-all')) {
            $query->whereHas('members', fn ($q) => $q->whereKey($user->id));
        }
    }
}
