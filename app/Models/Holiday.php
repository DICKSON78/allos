<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }
}
