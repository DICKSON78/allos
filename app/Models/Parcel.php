<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A letter or parcel that came in for a colleague, or that goes out with a courier. */
class Parcel extends Model
{
    public const KINDS = ['parcel', 'letter', 'documents', 'cheque', 'food', 'other'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }
}
