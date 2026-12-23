<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\MovesMoney;
use App\Models\Concerns\RecordsActivity;
use App\Services\PayrollService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One month of salaries: draft, submitted, approved, paid. */
class PayrollRun extends Model
{
    use Approvable, MovesMoney, RecordsActivity;

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'rates' => 'array', 'warnings' => 'array', 'calculated_at' => 'datetime', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'paid_on' => 'date:Y-m-d'];
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function title(): string
    {
        return $this->month->format('F Y');
    }

    public static function awaitingStatus(): string
    {
        return 'submitted';
    }

    public static function requesterColumn(): string
    {
        return 'prepared_by';
    }

    public function approverPermission(): string
    {
        return 'payroll.approve';
    }

    public function approvalLabel(): string
    {
        return "Payroll {$this->title()}";
    }

    public function approvalUrl(): string
    {
        return "/office/payroll/runs/{$this->id}";
    }

    public function approvalFields(): array
    {
        return ['month', 'sdl'];
    }

    public function approvalFacts(): array
    {
        return [
            'Employees' => (string) $this->payslips()->count(), 'Gross pay' => Money::format((int) $this->payslips()->sum('gross'), 'TZS'), 'Net pay' => Money::format((int) $this->payslips()->sum('net'), 'TZS'),
        ];
    }

    public function approvalSize(): ?int
    {
        return (int) $this->payslips()->sum('gross');
    }

    public function approvalLines(): array
    {
        return $this->payslips()->orderBy('id')->get(['id', 'name', 'gross', 'net'])->map(fn ($p) => ['text' => $p->name, 'quantity' => Money::format($p->gross, 'TZS'), 'amount' => Money::format($p->net, 'TZS')])->all();
    }

    public function applyDecision(User $by, bool $approve, ?string $comment): void
    {
        app(PayrollService::class)->finish($this, $by, $approve, $comment);
    }
}
