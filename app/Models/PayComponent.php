<?php

namespace App\Models;

use App\Services\PayrollCalculator;
use Illuminate\Database\Eloquent\Model;

/** A recurring allowance or deduction. "value" is shillings, or basis points of the basic salary. */
class PayComponent extends Model
{
    protected function casts(): array
    {
        return ['taxable' => 'boolean', 'pensionable' => 'boolean', 'before_tax' => 'boolean', 'active' => 'boolean'];
    }

    public function amount(?int $value, int $basic): int
    {
        $value ??= $this->value;

        return $this->calculation === 'percent' ? PayrollCalculator::share($basic, $value) : $value;
    }
}
