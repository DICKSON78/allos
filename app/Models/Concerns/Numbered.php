<?php

namespace App\Models\Concerns;

/** Numbers such as INV-2026-0001, without gaps or repeats within a year. Call inside a transaction. */
trait Numbered
{
    public static function nextNumber(): string
    {
        $start = static::PREFIX.'-'.now()->year.'-';
        $last = static::where('number', 'like', "{$start}%")->lockForUpdate()->pluck('number')
            ->map(fn ($n) => (int) substr($n, strlen($start)))->max();

        return $start.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
