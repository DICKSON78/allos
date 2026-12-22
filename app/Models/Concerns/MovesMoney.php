<?php

namespace App\Models\Concerns;

use App\Models\AccountEntry;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** For records that were paid from, or into, one of the company's accounts. */
trait MovesMoney
{
    public function entry(): MorphOne
    {
        return $this->morphOne(AccountEntry::class, 'source');
    }
}
