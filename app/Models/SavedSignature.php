<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Drawn once and used again. Every use asks for the password of its owner. */
class SavedSignature extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['strokes' => 'array'];
    }
}
