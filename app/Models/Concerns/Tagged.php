<?php

namespace App\Models\Concerns;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

trait Tagged
{
    /** Also forgets the tags of a record that goes: a polymorphic table has no foreign key for it. */
    protected static function bootTagged(): void
    {
        static::deleting(fn (self $model) => $model->tags()->detach());
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable')->orderBy('name');
    }

    /** @param list<string> $names new ones are made */
    public function addTags(array $names): void
    {
        $ids = array_map(fn ($n) => Tag::firstOrCreate(['name' => mb_substr($n, 0, 60)])->id, array_values(array_unique(array_filter(array_map(trim(...), $names)))));
        $this->tags()->syncWithoutDetaching($ids);
    }
}
