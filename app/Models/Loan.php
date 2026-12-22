<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\MovesMoney;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money lent by the company, taken back from the salary. pending, approved, active (paid out), completed. */
class Loan extends Model
{
    use Approvable, MovesMoney;

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'paid_out_on' => 'date:Y-m-d'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class);
    }

    public function balance(): int
    {
        return $this->amount - (int) $this->repayments->sum('amount');
    }

    public function approverPermission(): string
    {
        return 'payroll.approve';
    }

    public function approvalLabel(): string
    {
        return $this->kind === 'advance' ? 'Salary advance' : 'Staff loan';
    }

    public function approvalUrl(): string
    {
        return '/office/loans';
    }
}
