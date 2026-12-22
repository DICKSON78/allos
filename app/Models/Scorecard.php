<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The points one interviewer gave: criterion => 1 to 5. */
class Scorecard extends Model
{
    public const RECOMMENDATIONS = ['strong_yes', 'yes', 'no', 'strong_no'];

    protected function casts(): array
    {
        return ['scores' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
