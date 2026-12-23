<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Services\AttendanceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceCorrection extends Model
{
    use Approvable;

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approverPermission(): string
    {
        return 'leave.approve';
    }

    public function approvalLabel(): string
    {
        return 'Attendance correction';
    }

    public function approvalUrl(): string
    {
        return '/office/attendance/corrections';
    }

    public function approvalFields(): array
    {
        return ['date', 'in', 'out'];
    }

    public function approvalFacts(): array
    {
        return [
            'Day' => $this->date->format('j M Y'), 'In' => substr($this->in, 0, 5), 'Out' => $this->out ? substr($this->out, 0, 5) : null, 'Reason' => $this->reason,
        ];
    }

    public function applyDecision(User $by, bool $approve, ?string $comment): void
    {
        $this->update(['status' => $approve ? 'approved' : 'rejected']);

        if ($approve) {
            app(AttendanceService::class)->set($this->user, $this->date->toDateString(), substr($this->in, 0, 5), $this->out ? substr($this->out, 0, 5) : null, $by->id, mb_substr($this->reason, 0, 255));
        }
    }
}
