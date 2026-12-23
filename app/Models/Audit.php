<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Who changed what. Rows are only added, and the scheduler removes the ones that are older than config office.keep. */
class Audit extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        $never = fn () => throw new LogicException('The audit log cannot be changed.');
        static::updating($never);
        static::deleting($never);
    }

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }
}
