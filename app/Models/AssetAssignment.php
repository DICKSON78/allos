<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One handover. The receiver signs for it, and whoever takes it back signs the return. */
class AssetAssignment extends Model
{
    use Signable;

    protected function casts(): array
    {
        return ['assigned_at' => 'datetime', 'returned_at' => 'datetime', 'accepted_at' => 'datetime', 'due_back_on' => 'date:Y-m-d'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
