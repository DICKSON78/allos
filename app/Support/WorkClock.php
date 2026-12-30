<?php

namespace App\Support;

use App\Models\Holiday;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Counts minutes of working time. Nights, weekends and public holidays are left out. */
class WorkClock
{
    /**
     * @param  list<int>  $days  1 is Monday
     * @param  array<string, true>  $holidays  by date
     */
    public function __construct(private string $from = '08:00', private string $until = '17:00', private array $days = [1, 2, 3, 4, 5], private array $holidays = []) {}

    /** With the hours of Support, Settings and the holidays of HR. */
    public static function make(): self
    {
        $s = Setting::support();

        return new self($s['support_from'], $s['support_until'], array_map(intval(...), explode(',', $s['support_days'])), Holiday::pluck('date')->mapWithKeys(fn ($d) => [$d->toDateString() => true])->all());
    }

    /** The moment at which this much working time has passed. */
    public function add(CarbonInterface $start, int $minutes): CarbonImmutable
    {
        $at = CarbonImmutable::instance($start);
        $left = $minutes * 60;

        // Ten years are more than enough, and stop a calendar that has no working day at all.
        for ($i = 0; $i < 3700; $i++) {
            [$open, $close] = $this->hours($at);

            if ($open && $at->lt($close)) {
                $at = $at->max($open);
                $free = $close->getTimestamp() - $at->getTimestamp();

                if ($left <= $free) {
                    return $at->addSeconds($left);
                }

                $left -= $free;
            }

            $at = $at->addDay()->startOfDay();
        }

        return $at;
    }

    /** Working minutes from one moment to the other. Zero when the second is not later. */
    public function between(CarbonInterface $start, CarbonInterface $end): int
    {
        $at = CarbonImmutable::instance($start);
        $seconds = 0;

        while ($at->lt($end)) {
            [$open, $close] = $this->hours($at);

            if ($open) {
                $seconds += max(0, min($close->getTimestamp(), $end->getTimestamp()) - max($open->getTimestamp(), $at->getTimestamp()));
            }

            $at = $at->addDay()->startOfDay();
        }

        return intdiv($seconds, 60);
    }

    /** The day some working days later, at the same time. */
    public function addDays(CarbonInterface $start, int $days): CarbonImmutable
    {
        $at = CarbonImmutable::instance($start);

        for ($i = 0; $days > 0 && $i < 3700; $i++) {
            $at = $at->addDay();
            $days -= $this->hours($at)[0] ? 1 : 0;
        }

        return $at;
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable} */
    private function hours(CarbonImmutable $day): array
    {
        return in_array($day->dayOfWeekIso, $this->days, true) && ! isset($this->holidays[$day->toDateString()])
            ? [$day->setTimeFromTimeString($this->from), $day->setTimeFromTimeString($this->until)] : [null, null];
    }
}
