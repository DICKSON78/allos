<?php

namespace App\Models\Concerns;

/** Documents with a total that is settled by one or more payments. */
trait Payable
{
    public function paid(): int
    {
        return (int) $this->payments->sum('amount');
    }

    public function late(): bool
    {
        return $this->due_on->endOfDay()->isPast();
    }
}
