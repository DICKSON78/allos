<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The clock somebody has running on a task. */
class TaskTimer extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['started_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** Stops the clock and writes the time down. */
    public function stop(): TimeLog
    {
        $minutes = min(1440, max(1, (int) round($this->started_at->diffInMinutes(now(), true))));
        $log = $this->task->timeLogs()->create(['user_id' => $this->user_id, 'minutes' => $minutes, 'worked_on' => $this->started_at->toDateString()]);
        $this->delete();

        return $log;
    }
}
