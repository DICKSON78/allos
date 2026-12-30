<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Who gets a new lead that fits. With more than one person, they take turns. */
class AssignmentRule extends Model
{
    protected function casts(): array
    {
        return ['rules' => 'array', 'user_ids' => 'array', 'active' => 'boolean'];
    }
}
