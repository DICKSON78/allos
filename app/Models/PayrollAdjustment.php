<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something paid or taken once, in one month: a bonus, a refund, a penalty. */
class PayrollAdjustment extends Model
{
    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'taxable' => 'boolean', 'pensionable' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
