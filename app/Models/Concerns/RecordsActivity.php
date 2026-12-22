<?php

namespace App\Models\Concerns;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait RecordsActivity
{
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject');
    }

    public function record(string $description): void
    {
        $this->activities()->create(['user_id' => auth()->id(), 'description' => mb_substr($description, 0, 255)]);
    }
}
