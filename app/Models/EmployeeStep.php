<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the list for somebody who joins or leaves. */
class EmployeeStep extends Model
{
    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
