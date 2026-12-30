<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Tagged;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One piece of work that may be sold to a client. */
class Deal extends Model
{
    use HasAttachments, RecordsActivity, Tagged;

    public const STATUSES = ['open', 'won', 'lost'];

    protected function casts(): array
    {
        return ['expected_on' => 'date:Y-m-d', 'closed_at' => 'datetime', 'stage_since' => 'datetime', 'cold_told_at' => 'datetime', 'custom' => 'array'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'pipeline_stage_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(SalesActivity::class);
    }

    public function emails(): HasMany
    {
        return $this->hasMany(CrmEmail::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(SequenceRun::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(DealMove::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('deals.status', 'open');
    }

    /** Open deals nobody has touched for longer than their stage allows, and without a next step. */
    public function scopeCold(Builder $query): void
    {
        $query->open()->whereHas('stage', fn ($s) => $s->whereNotNull('cold_days')->whereRaw('deals.stage_since < date_sub(?, interval pipeline_stages.cold_days day)', [now()])
            ->whereRaw('not exists (select 1 from sales_activities a where a.deal_id = deals.id and (a.done_at >= date_sub(?, interval pipeline_stages.cold_days day) or (a.done_at is null and a.due_at >= ?)))', [now(), now()]));
    }

    public function url(): string
    {
        return "/office/deals/{$this->id}";
    }
}
