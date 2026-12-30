<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractTemplate extends Model
{
    protected function casts(): array
    {
        return ['reviewed' => 'boolean'];
    }
}
