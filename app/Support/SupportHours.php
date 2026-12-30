<?php

namespace App\Support;

use App\Models\Contract;
use App\Models\TicketTime;
use Carbon\CarbonImmutable;

/** What a contract includes each month, what was used of it, and what is above it. */
class SupportHours
{
    /** @return list<array{month: string, included: int, carried: int, used: int, extra: int}> all months so far, the newest first */
    public static function months(Contract $contract, ?CarbonImmutable $until = null): array
    {
        $until = ($until ?? CarbonImmutable::today())->startOfMonth();
        $end = $contract->ends_on ? CarbonImmutable::instance($contract->ends_on)->startOfMonth() : null;
        $used = TicketTime::where('contract_id', $contract->id)->where('covered', true)->selectRaw("date_format(worked_on, '%Y-%m') as month, sum(minutes) as total")->groupBy('month')->pluck('total', 'month');
        [$months, $carried] = [[], 0];

        for ($m = CarbonImmutable::instance($contract->starts_on)->startOfMonth(); $m->lte($until) && (! $end || $m->lte($end)); $m = $m->addMonth()) {
            $minutes = (int) ($used[$m->format('Y-m')] ?? 0);
            $free = $contract->included_minutes + $carried;
            $months[] = ['month' => $m->format('Y-m'), 'included' => $contract->included_minutes, 'carried' => $carried, 'used' => $minutes, 'extra' => max(0, $minutes - $free)];
            $carried = $contract->carry_over ? max(0, $free - $minutes) : 0;
        }

        return array_reverse($months);
    }

    /** @return array{month: string, included: int, carried: int, used: int, extra: int}|null */
    public static function month(Contract $contract, ?CarbonImmutable $day = null): ?array
    {
        $day ??= CarbonImmutable::today();
        $month = self::months($contract, $day)[0] ?? null;

        return $month && $month['month'] === $day->format('Y-m') ? $month : null;
    }
}
