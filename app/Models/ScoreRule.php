<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Points for leads that fit. The sum says whom to call first. */
class ScoreRule extends Model
{
    protected function casts(): array
    {
        return ['rules' => 'array', 'active' => 'boolean'];
    }
}
