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
}
