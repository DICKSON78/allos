<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One attempt to get in, whether it worked or not. */
class SignIn extends Model
{
    public const RESULTS = ['signed_in', 'wrong_password', 'wrong_code', 'signed_out', 'password_reset'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** Only right for the guard "web". */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
