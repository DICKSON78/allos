<?php

namespace App\Models;

use App\Models\Concerns\MovesMoney;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillPayment extends Model
{
    use MovesMoney;

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
