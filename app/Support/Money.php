<?php

namespace App\Support;

use InvalidArgumentException;

/** Amounts are integers in the smallest unit in everyday use: whole shillings for TZS, cents for USD. */
class Money
{
    public static function decimals(string $currency): int
    {
        return $currency === 'TZS' ? 0 : 2;
    }

    /** Parses "1250" or "12.50" without going through floats. */
    public static function parse(string|int|float $value, string $currency): int
    {
        $decimals = self::decimals($currency);
        $value = str_replace(',', '', trim((string) $value));

        if (! preg_match('/^(\d{1,13})(?:\.(\d+))?$/', $value, $m)) {
            throw new InvalidArgumentException('Invalid amount.');
        }

        $fraction = rtrim($m[2] ?? '', '0');

        if (strlen($fraction) > $decimals) {
            throw new InvalidArgumentException("{$currency} amounts allow {$decimals} decimal places.");
        }

        return (int) ($m[1].str_pad($fraction, $decimals, '0'));
    }

    public static function format(int $amount, string $currency): string
    {
        $decimals = self::decimals($currency);

        return $currency.' '.number_format($amount / 10 ** $decimals, $decimals);
    }
}
