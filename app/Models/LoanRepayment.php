<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanRepayment extends Model
{
    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d'];
    }
}
