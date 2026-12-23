<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One level of one request: waiting for the levels before it, current, approved or rejected. */
class ApprovalStep extends Model
{
    protected $hidden = ['approvable_type', 'approvable_id', 'requester_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['signature' => 'boolean'];
    }

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }
}
