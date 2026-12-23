<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use Approvable, HasAttachments;

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function approverPermission(): string
    {
        return 'leave.approve';
    }

    public function approvalLabel(): string
    {
        return 'Leave request';
    }

    public function approvalUrl(): string
    {
        return '/office/leave';
    }

    public function approvalFields(): array
    {
        return ['leave_type_id', 'starts_on', 'ends_on', 'days'];
    }

    public function approvalFacts(): array
    {
        return [
            'Leave' => $this->type->name, 'From' => $this->starts_on->format('j M Y'), 'To' => $this->ends_on->format('j M Y'), 'Days' => (string) $this->days, 'Reason' => $this->reason,
        ];
    }

    public function approvalSize(): ?int
    {
        return (int) $this->days;
    }
}
