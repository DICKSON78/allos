<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetMaintenance extends Model
{
    public const KINDS = ['repair', 'service', 'inspection'];

    public const STATUSES = ['reported', 'planned', 'in_progress', 'done', 'cancelled'];

    protected function casts(): array
    {
        return ['planned_on' => 'date:Y-m-d', 'completed_on' => 'date:Y-m-d'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
