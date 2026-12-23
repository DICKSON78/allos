<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the reception wrote down for a colleague who could not be reached. */
class PhoneMessage extends Model
{
    protected function casts(): array
    {
        return ['urgent' => 'boolean', 'call_back' => 'boolean', 'done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }
}
