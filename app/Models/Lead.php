<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    use HasAttachments, RecordsActivity;

    public const STATUSES = ['new', 'contacted', 'qualified', 'proposal', 'won', 'lost'];

    /** How likely a lead of this status is to become work, in percent. Used for the forecast. */
    public const CHANCE = ['new' => 10, 'contacted' => 20, 'qualified' => 40, 'proposal' => 60];

    public const SOURCES = ['website', 'referral', 'social', 'event', 'call', 'tender', 'manual'];

    public const LOST_REASONS = ['price', 'competitor', 'no_budget', 'no_answer', 'timing', 'not_a_fit', 'other'];

    protected function casts(): array
    {
        return ['expected_on' => 'date:Y-m-d', 'closed_at' => 'datetime'];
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

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn('status', ['won', 'lost']);
    }

    public function title(): string
    {
        return $this->organization ?: $this->name;
    }
}
