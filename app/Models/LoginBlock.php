<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nobody can sign in from this address, or to this account from a device that it does not know. */
class LoginBlock extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'until' => 'datetime', 'lifted_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }

    public function scopeInForce(Builder $query): void
    {
        $query->whereNull('lifted_at')->where(fn ($q) => $q->whereNull('until')->orWhere('until', '>', now()));
    }
}
