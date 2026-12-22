<?php

namespace App\Models\Concerns;

use App\Models\Approval;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** For models with user_id and status that need a decision from someone else. */
trait Approvable
{
    abstract public function approverPermission(): string;

    abstract public function approvalLabel(): string;

    abstract public function approvalUrl(): string;

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }
}
