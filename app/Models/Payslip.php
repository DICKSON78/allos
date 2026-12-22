<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A copy of everything that was used, so later changes to an employee never alter an old payslip. */
class Payslip extends Model
{
    public const AMOUNTS = ['basic', 'gross', 'taxable', 'pensionable', 'paye', 'nssf_employee', 'nssf_employer', 'wcf', 'heslb', 'other_deductions', 'net'];

    protected $hidden = ['details'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'details' => 'encrypted:array'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
