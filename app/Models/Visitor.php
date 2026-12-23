<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One visit: expected, in the building, or over. */
class Visitor extends Model
{
    public const ID_TYPES = ['national_id', 'driving_licence', 'passport', 'voter_card', 'work_card', 'other'];

    public const ANSWERS = ['coming', 'wait', 'busy'];

    protected function casts(): array
    {
        return ['expected_at' => 'datetime', 'checked_in_at' => 'datetime', 'checked_out_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function scopeInside(Builder $query): void
    {
        $query->whereNotNull('checked_in_at')->whereNull('checked_out_at');
    }

    /** Not here yet. Guests of a meeting that is only online never come to the desk. */
    public function scopeExpected(Builder $query): void
    {
        $query->whereNull('checked_in_at')->where(fn ($q) => $q->whereNull('meeting_id')
            ->orWhereHas('meeting', fn ($m) => $m->whereNotNull('room_id')->orWhereNull('link')));
    }

    /** The lowest number that nobody in the building wears. */
    public static function freeBadge(): string
    {
        $used = static::inside()->pluck('badge')->all();

        for ($n = 1; in_array((string) $n, $used, true); $n++);

        return (string) $n;
    }
}
