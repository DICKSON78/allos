<?php

namespace Tests\Unit;

use App\Support\WorkClock;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class WorkClockTest extends TestCase
{
    private function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Africa/Dar_es_Salaam');
    }

    public function test_time_only_passes_while_the_office_is_open(): void
    {
        $clock = new WorkClock('08:00', '17:00', [1, 2, 3, 4, 5], ['2026-12-25' => true]);

        // 2026-12-23 is a Wednesday, and the 25th is a holiday on a Friday.
        foreach ([
            ['2026-12-23 09:00', 60, '2026-12-23 10:00'],
            ['2026-12-23 16:30', 60, '2026-12-24 08:30'],
            ['2026-12-23 08:00', 540, '2026-12-23 17:00'],
            ['2026-12-23 22:15', 60, '2026-12-24 09:00'],
            ['2026-12-23 05:00', 60, '2026-12-23 09:00'],
            ['2026-12-24 16:00', 120, '2026-12-28 09:00'],
            ['2026-12-26 12:00', 480, '2026-12-28 16:00'],
            ['2026-12-21 08:00', 2400, '2026-12-28 12:00'],
        ] as [$from, $minutes, $to]) {
            $this->assertSame($to, $clock->add($this->at($from), $minutes)->format('Y-m-d H:i'), "{$minutes} minutes from {$from}");
            $this->assertSame($minutes, $clock->between($this->at($from), $this->at($to)), "from {$from} to {$to}");
        }

        $this->assertSame(0, $clock->between($this->at('2026-12-23 17:00'), $this->at('2026-12-24 08:00')));
        $this->assertSame(0, $clock->between($this->at('2026-12-24 08:00'), $this->at('2026-12-23 08:00')));
        $this->assertSame('2026-12-28', $clock->addDays($this->at('2026-12-23 10:00'), 2)->toDateString());
    }

    public function test_a_calendar_without_working_days_does_not_hang(): void
    {
        $clock = new WorkClock('08:00', '17:00', [], []);
        $this->assertGreaterThan(2030, $clock->add($this->at('2026-12-23 09:00'), 60)->year);
    }
}
