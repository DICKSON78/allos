<?php

namespace App\Models;

use App\Models\Concerns\MovesMoney;
use Illuminate\Database\Eloquent\Model;

class LoanRepayment extends Model
{
    use MovesMoney;

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d'];
    }
}
