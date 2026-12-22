<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A walk through the office to see whether everything on the list is really there. */
class AssetAudit extends Model
{
    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(AssetAuditItem::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }
}
