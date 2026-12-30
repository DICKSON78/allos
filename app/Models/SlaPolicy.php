<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** How fast support promises to answer and to solve, in working minutes for each priority. */
class SlaPolicy extends Model
{
    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'times' => 'array'];
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /** @return array{0: int, 1: int} minutes to the first answer and to the solution */
    public static function minutes(?Contract $contract, string $priority): array
    {
        $policy = $contract?->slaPolicy ?? static::where('is_default', true)->first();

        return $policy->times[$priority] ?? config("office.support.times.{$priority}");
    }
}
