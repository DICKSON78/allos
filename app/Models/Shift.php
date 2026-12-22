<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    protected function casts(): array
    {
        return ['days' => 'array', 'is_default' => 'boolean'];
    }

    public function overnight(): bool
    {
        return $this->ends_at <= $this->starts_at;
    }

    public function worksOn(CarbonImmutable $date): bool
    {
        return in_array($date->dayOfWeekIso, $this->days, true);
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function times(CarbonImmutable $date): array
    {
        return [$date->setTimeFromTimeString($this->starts_at), $date->addDays($this->overnight() ? 1 : 0)->setTimeFromTimeString($this->ends_at)];
    }

    /** The day a check-in belongs to: after midnight a night shift still belongs to the day before. */
    public function dayOf(CarbonImmutable $moment): CarbonImmutable
    {
        return $this->overnight() && $moment->format('H:i:s') < $this->ends_at ? $moment->subDay()->startOfDay() : $moment->startOfDay();
    }
}
