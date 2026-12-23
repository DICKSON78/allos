<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model
{
    protected function casts(): array
    {
        return ['roles' => 'array'];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can('documents.manage')) {
            return;
        }

        $query->where(function ($q) use ($user) {
            $q->whereNull('roles');

            foreach (array_filter([$user->roleName()]) as $role) {
                $q->orWhereJsonContains('roles', $role);
            }
        });
    }
}
