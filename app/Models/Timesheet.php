<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One month of attendance, signed by the employee and then by a manager. */
class Timesheet extends Model
{
    use Signable;

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'content' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What the signatures are tied to. */
    public function signedText(): string
    {
        return $this->user_id.'|'.$this->month->toDateString().'|'.json_encode($this->content);
    }

    /** False when the days were changed after somebody signed. */
    public function intact(): bool
    {
        return $this->signatures->every(fn (Signature $s) => $s->content_hash === hash('sha256', $this->signedText()));
    }

    /** Signed months are closed until a manager returns them. */
    public static function closed(int $userId, string $date): bool
    {
        return static::where('user_id', $userId)->whereDate('month', substr($date, 0, 7).'-01')->whereIn('status', ['submitted', 'approved'])->exists();
    }

    public function signedContent(Signature $signature): ?string
    {
        return $this->signedText();
    }
}
