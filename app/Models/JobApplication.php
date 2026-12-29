<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One person who wants one job. */
class JobApplication extends Model
{
    use HasAttachments, RecordsActivity;

    /** The way through hiring, in order. */
    public const STAGES = ['received', 'shortlisted', 'interview', 'offer'];

    public const STATUSES = [...self::STAGES, 'hired', 'rejected', 'withdrawn'];

    public const SOURCES = ['website', 'referral', 'linkedin', 'job_board', 'social_media', 'university', 'agency', 'other'];

    public const REASONS = ['experience', 'skills', 'interview', 'salary', 'other_candidate', 'position_filled', 'no_show', 'other'];

    protected function casts(): array
    {
        return ['stage_at' => 'datetime', 'closed_at' => 'datetime', 'answers' => 'array', 'profile' => 'array'];
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The account of the person who applied, when there is one. */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ApplicationMessage::class);
    }

    public function cv(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'cv_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ApplicationNote::class);
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class);
    }

    /** What the department found out about the candidate. */
    public function assessment(): HasOne
    {
        return $this->hasOne(Assessment::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(JobOffer::class);
    }

    /** The steps that the applicant sees. */
    public const PUBLIC_STAGES = ['applied', 'under_review', 'interview', 'offer', 'successful'];

    /** What the applicant reads. An offer that is still prepared or waits for approval stays our secret. */
    public function publicStatus(): string
    {
        return match ($this->status) {
            'received' => 'applied', 'shortlisted' => 'under_review', 'interview' => 'interview', 'hired' => 'successful', 'rejected' => 'not_selected', 'withdrawn' => 'withdrawn',
            default => $this->offers->contains(fn ($o) => $o->sent_at !== null && $o->status !== 'withdrawn') ? 'offer' : ($this->interviews->isNotEmpty() ? 'interview' : 'under_review'),
        };
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::STAGES);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::STAGES, true);
    }
}
