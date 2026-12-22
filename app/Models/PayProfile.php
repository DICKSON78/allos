<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How one employee is paid. The salary itself is in SalaryRevision. */
class PayProfile extends Model
{
    use RecordsActivity;

    public const CONTRACTS = ['permanent', 'fixed_term', 'part_time', 'internship'];

    public const TAX_STATUSES = ['resident', 'non_resident', 'secondary'];

    public const METHODS = ['bank', 'mobile_money', 'cash'];

    /** Kept encrypted in "details". */
    public const DETAILS = ['bank_name', 'bank_branch', 'account_name', 'account_number', 'mobile_number', 'tin', 'nssf_number', 'heslb_number', 'national_id'];

    protected function casts(): array
    {
        return ['contract_starts_on' => 'date:Y-m-d', 'contract_ends_on' => 'date:Y-m-d', 'nssf' => 'boolean', 'heslb' => 'boolean', 'active' => 'boolean', 'details' => 'encrypted:array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(PayGrade::class, 'pay_grade_id');
    }

    /** What is missing before money can be sent. */
    public function missingPaymentDetails(): bool
    {
        $needed = ['bank' => ['bank_name', 'account_number'], 'mobile_money' => ['mobile_number'], 'cash' => []][$this->payment_method];

        return collect($needed)->contains(fn ($key) => empty($this->details[$key]));
    }
}
