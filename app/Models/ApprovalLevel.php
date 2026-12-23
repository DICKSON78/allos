<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A rule: who decides about one kind of request, and in which order. */
class ApprovalLevel extends Model
{
    /** Whoever holds the permission for this kind of request, the manager of the person who asks, a role, or one person. */
    public const KINDS = ['permission', 'manager', 'role', 'user'];

    protected function casts(): array
    {
        return ['signature' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
