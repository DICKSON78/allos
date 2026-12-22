<?php

namespace App\Models;

use App\Models\Concerns\Signable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use Signable;

    public const PLACES = ['office', 'remote', 'field'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'checked_in_at' => 'datetime', 'checked_out_at' => 'datetime', 'expected_in' => 'datetime', 'expected_out' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /** Minutes worked. The break only comes off a day long enough to have had one. */
    public function worked(): int
    {
        if (! $this->checked_out_at) {
            return 0;
        }

        $span = (int) $this->checked_in_at->diffInMinutes($this->checked_out_at);

        return $span >= $this->break_minutes + 240 ? $span - $this->break_minutes : $span;
    }

    /** Minutes after the start of the shift, once the allowed delay is over. */
    public function late(): int
    {
        $late = $this->expected_in ? (int) $this->expected_in->diffInMinutes($this->checked_in_at) : 0;

        return $late > $this->grace_minutes ? $late : 0;
    }

    public function early(): int
    {
        return $this->expected_out && $this->checked_out_at ? max(0, (int) $this->checked_out_at->diffInMinutes($this->expected_out)) : 0;
    }

    /** Time after the shift, or all of it on a day off. */
    public function extra(): int
    {
        if (! $this->checked_out_at) {
            return 0;
        }

        return $this->expected_out ? max(0, (int) $this->expected_out->max($this->checked_in_at)->diffInMinutes($this->checked_out_at)) : $this->worked();
    }
}
