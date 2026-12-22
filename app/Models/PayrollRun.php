<?php

namespace App\Models;

use App\Models\Concerns\MovesMoney;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One month of salaries: draft, submitted, approved, paid. */
class PayrollRun extends Model
{
    use MovesMoney, RecordsActivity;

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
}
