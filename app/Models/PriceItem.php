<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A service or product with its usual price, to fill in quotations and invoices quickly. */
class PriceItem extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
