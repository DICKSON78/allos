<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A plan that makes the same invoice every month, quarter or year. */
class RecurringInvoice extends Model
{
    protected function casts(): array
    {
        return ['next_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'items' => 'array', 'active' => 'boolean', 'email' => 'boolean'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
