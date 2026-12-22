<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** A bank account, cash box or mobile money line of the company. */
class Account extends Model
{
    public const KINDS = ['bank', 'cash', 'mobile_money'];

    protected function casts(): array
    {
        return ['opened_on' => 'date:Y-m-d', 'active' => 'boolean', 'opening_balance' => 'integer'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(AccountEntry::class);
    }

    public function balance(?string $before = null): int
    {
        return $this->opening_balance + (int) $this->entries()->when($before, fn ($q) => $q->where('happened_on', '<', $before))->sum('amount');
    }

    /** For the "which account" field of payment forms. */
    public static function choices(): Collection
    {
        return static::where('active', true)->orderBy('name')->get(['id', 'name', 'currency']);
    }
}
