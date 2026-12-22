<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One movement of money. Entries with a source belong to a payment recorded elsewhere. */
class AccountEntry extends Model
{
    /** What people may enter by hand, and whether it counts as income or a cost in the report. */
    public const INCOME = ['other_income', 'interest', 'refund_received'];

    public const COSTS = [...Bill::CATEGORIES, 'bank_charges', 'income_tax'];

    /** Money that comes in without being earned, or goes out to settle something counted already. */
    public const OTHER_IN = ['capital', 'loan_received'];

    public const OTHER_OUT = ['pay_taxes_and_contributions', 'VAT_paid', 'withholding_tax_paid', 'loan_repaid', 'owner_payment'];

    protected function casts(): array
    {
        return ['happened_on' => 'date:Y-m-d', 'checked_at' => 'datetime', 'amount' => 'integer'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
