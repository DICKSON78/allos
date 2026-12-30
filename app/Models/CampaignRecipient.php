<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignRecipient extends Model
{
    public const STATUSES = ['waiting', 'sending', 'sent', 'skipped', 'failed', 'bounced'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'clicked_at' => 'datetime', 'replied_at' => 'datetime', 'out_at' => 'datetime'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
