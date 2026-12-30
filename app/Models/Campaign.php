<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One email to many people who fit the same conditions. */
class Campaign extends Model
{
    use RecordsActivity;

    public const STATUSES = ['draft', 'scheduled', 'sending', 'paused', 'finished'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'links' => 'array', 'everybody' => 'boolean', 'send_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function url(): string
    {
        return "/office/crm/campaigns/{$this->id}";
    }
}
