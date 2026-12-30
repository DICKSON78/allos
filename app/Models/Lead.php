<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Tagged;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    use HasAttachments, RecordsActivity, Tagged;

    public const STATUSES = ['new', 'contacted', 'qualified', 'converted', 'lost'];

    /** Those somebody can choose. Converting and losing need more than a status. */
    public const OPEN = ['new', 'contacted', 'qualified'];

    public const SOURCES = ['website', 'email', 'referral', 'social', 'event', 'call', 'tender', 'manual'];

    public const LOST_REASONS = ['price', 'competitor', 'no_budget', 'no_answer', 'timing', 'not_a_fit', 'other'];

    protected function casts(): array
    {
        return ['expected_on' => 'date:Y-m-d', 'closed_at' => 'datetime', 'custom' => 'array'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(SalesActivity::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function emails(): HasMany
    {
        return $this->hasMany(CrmEmail::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(SequenceRun::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN);
    }

    public function title(): string
    {
        return $this->organization ?: $this->name;
    }
}
