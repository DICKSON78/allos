<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One way of selling, with its own steps. */
class Pipeline extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function stages(): HasMany
    {
        return $this->hasMany(PipelineStage::class)->orderBy('position')->orderBy('id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    /** @return Collection<int, self> the ones in use, in their order, with their stages */
    public static function choices(): Collection
    {
        return static::with('stages')->where('active', true)->orderBy('position')->orderBy('id')->get();
    }
}
