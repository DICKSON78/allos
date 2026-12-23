<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected function casts(): array
    {
        return ['blocked_at' => 'datetime'];
    }

    /** Suppliers the company still buys from. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('blocked_at');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(SupplierQuote::class);
    }

    public function purchaseRequests(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }
}
