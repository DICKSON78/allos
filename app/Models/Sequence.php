<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Emails and follow-ups that happen one after the other, until the person answers. */
class Sequence extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean', 'auto' => 'boolean', 'rules' => 'array'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(SequenceStep::class)->orderBy('position');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(SequenceRun::class);
    }
}
