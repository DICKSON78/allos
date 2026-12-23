<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Approval extends Model
{
    use Signable;

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** The approver who was away, when a colleague decided for them. */
    public function absent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of');
    }

    public function signedContent(Signature $signature): ?string
    {
        return $this->approvable?->approvalContent();
    }

    public function signedLabel(): string
    {
        return $this->approvable->approvalLabel();
    }
}
