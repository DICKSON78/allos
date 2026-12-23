<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** People who can be mentioned together, for example @developers. */
class UserGroup extends Model
{
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_group_user');
    }
}
