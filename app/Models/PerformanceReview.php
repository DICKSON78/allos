<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerformanceReview extends Model
{
    use Signable;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function signedText(): string
    {
        return json_encode($this->only('period', 'rating', 'achievements', 'improvements', 'goals', 'employee_comment'));
    }

    public function signedContent(Signature $signature): ?string
    {
        return $this->signedText();
    }
}
