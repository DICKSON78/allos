<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Dates that come back every few months on the same day. The 31st falls on the last day of shorter months. */
class Repeats
{
    public const MONTHS = ['monthly' => 1, 'quarterly' => 3, 'half_yearly' => 6, 'yearly' => 12];

    public static function after(DateTimeInterface $date, string $repeats, int $day): CarbonImmutable
    {
        $next = CarbonImmutable::instance($date)->startOfMonth()->addMonths(self::MONTHS[$repeats]);

        return $next->setDay(min($day, $next->daysInMonth));
    }
}
