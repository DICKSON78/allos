<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A department judges a candidate after the interviews. Without a pass nobody is hired. */
class Assessment extends Model
{
    use HasAttachments;

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'submitted_at' => 'datetime', 'score' => 'float'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** One person who does it. Without one it is the head of the department. */
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessor_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** Those which this person answers. */
    public function scopeGivenTo(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where('assessor_id', $user->id)
            ->orWhere(fn ($q) => $q->whereNull('assessor_id')->whereHas('department', fn ($q) => $q->where('lead_id', $user->id))));
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->unless($user->can('careers.manage'), fn ($q) => $q->givenTo($user));
    }

    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('submitted_at')->whereHas('application', fn ($q) => $q->open());
    }

    public function responsible(): ?User
    {
        return $this->assessor_id ? $this->assessor : $this->department?->lead;
    }
}
