<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\MovesMoney;
use App\Support\Money;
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

    public function approvalFields(): array
    {
        return ['kind', 'amount', 'installment', 'starts_on'];
    }

    public function approvalFacts(): array
    {
        return [
            'Amount' => Money::format($this->amount, 'TZS'), 'Paid back each month' => Money::format((int) $this->installment, 'TZS'), 'Starting' => $this->starts_on?->format('F Y'), 'Reason' => $this->reason,
        ];
    }

    public function approvalSize(): ?int
    {
        return $this->amount;
    }
}
