<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Backup extends Model
{
    protected function casts(): array
    {
        return ['copies' => 'array', 'check_passed' => 'boolean', 'finished_at' => 'datetime', 'checked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function folder(): string
    {
        return config('office.backup.path').'/'.$this->name;
    }
}
