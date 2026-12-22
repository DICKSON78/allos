<?php

namespace App\Models;

use App\Models\Concerns\MovesMoney;
use App\Models\Concerns\Numbered;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Takes back a part of a sent invoice, or all of it. "refund" is money given back to the client. */
class CreditNote extends Model
{
    use MovesMoney, Numbered;

    public const PREFIX = 'CN';

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'refunded_on' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
