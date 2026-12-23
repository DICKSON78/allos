<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Extra hours. Once approved they are paid with the next payroll. */
class Overtime extends Model
{
    use Approvable;

    public const KINDS = ['normal', 'rest_day', 'night'];

    protected function casts(): array
    {
        return ['worked_on' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    public function approverPermission(): string
    {
        return 'leave.approve';
    }

    public function approvalLabel(): string
    {
        return 'Overtime';
    }

    public function approvalUrl(): string
    {
        return '/office/overtime';
    }

    public function approvalFields(): array
    {
        return ['worked_on', 'minutes', 'kind'];
    }

    public function approvalFacts(): array
    {
        return [
            'Day' => $this->worked_on->format('j M Y'), 'Hours' => intdiv($this->minutes, 60).':'.str_pad((string) ($this->minutes % 60), 2, '0', STR_PAD_LEFT), 'Kind' => ucfirst(str_replace('_', ' ', $this->kind)), 'Reason' => $this->reason,
        ];
    }

    public function approvalSize(): ?int
    {
        return intdiv($this->minutes, 60);
    }
}
