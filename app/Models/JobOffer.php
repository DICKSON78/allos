<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\Numbered;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** draft, pending, approved or rejected in the office; then sent, accepted, declined or withdrawn. */
class JobOffer extends Model
{
    use Approvable, Numbered;

    public const PREFIX = 'OFF';

    /** Only one of these at a time for each candidate. */
    public const LIVE = ['draft', 'pending', 'approved', 'rejected', 'sent', 'accepted'];

    protected $hidden = ['token', 'decided_ip'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d', 'sent_at' => 'datetime', 'viewed_at' => 'datetime', 'decided_at' => 'datetime', 'strokes' => 'array'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', self::LIVE);
    }

    public function displayStatus(): string
    {
        return $this->status === 'sent' && $this->valid_until->endOfDay()->isPast() ? 'expired' : $this->status;
    }

    public function publicUrl(): string
    {
        return url("/offer/{$this->token}");
    }

    public function approverPermission(): string
    {
        return 'payroll.approve';
    }

    public function approvalLabel(): string
    {
        return "Job offer {$this->number}";
    }

    public function approvalUrl(): string
    {
        return "/office/offers/{$this->id}";
    }
}
