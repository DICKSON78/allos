<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    /** Monday to Friday, without public holidays: what a leave request uses up. */
    public function leaveDays(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $holidays = Holiday::whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->filter(fn (Holiday $h) => $h->date->isWeekday())->count();

        return $this->workingDays($from, $to) - $holidays;
    }

    /** Monday to Friday, public holidays included. */
    public function workingDays(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $from->diffInWeekdays($to->addDay());
    }

    /** What a request of this type uses up. */
    public function daysOf(LeaveType $type, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return $type->calendar_days ? (int) $from->diffInDays($to) + 1 : $this->leaveDays($from, $to);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function balances(User $user, int $year): Collection
    {
        return $this->balancesOf(collect([$user]), $year)[$user->id];
    }

    /**
     * Days left of every type for each active employee.
     *
     * @return Collection<int, array{id: int, name: string, left: Collection<int, int>}>
     */
    public function team(int $year): Collection
    {
        $people = User::active()->orderBy('name')->get(['id', 'name', 'started_on', 'created_at']);
        $balances = $this->balancesOf($people, $year);

        return $people->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'left' => $balances[$u->id]->pluck('remaining', 'id')]);
    }

    /**
     * @param  Collection<int, User>  $people
     * @return array<int, Collection<int, array<string, mixed>>> keyed by user
     */
    private function balancesOf(Collection $people, int $year): array
    {
        $types = LeaveType::orderBy('name')->get();
        $since = $year - max(1, (int) $types->max('cycle_years')) + 1;
        $ids = $people->pluck('id');
        $requests = LeaveRequest::whereIn('user_id', $ids)->whereIn('status', ['approved', 'pending'])->whereYear('starts_on', '>=', $since)->whereYear('starts_on', '<=', $year)
            ->get(['user_id', 'leave_type_id', 'status', 'starts_on', 'days'])->groupBy(fn ($r) => "{$r->user_id}-{$r->leave_type_id}");
        $changes = LeaveAdjustment::whereIn('user_id', $ids)->whereBetween('year', [$since, $year])->get()->groupBy(fn ($r) => "{$r->user_id}-{$r->leave_type_id}");
        $result = [];

        foreach ($people as $user) {
            $started = $user->started_on ?? $user->created_at;
            $result[$user->id] = $types->map(function (LeaveType $type) use ($user, $started, $year, $requests, $changes) {
                // Cycles longer than a year follow each other from the year somebody started.
                $first = $year - max(0, $year - $started->year) % $type->cycle_years;
                $used = $requests->get("{$user->id}-{$type->id}", collect())->filter(fn ($r) => $r->starts_on->year >= $first);
                $approved = (int) $used->where('status', 'approved')->sum('days');
                $allowance = $this->allowance($type, $started, $year) + (int) $changes->get("{$user->id}-{$type->id}", collect())->where('year', '>=', $first)->sum('days');

                return [
                    ...$type->only('id', 'name', 'days', 'pay_percent', 'cycle_years', 'calendar_days', 'accrues', 'note'),
                    'cycle_from' => $first, 'allowance' => $allowance, 'approved' => $approved, 'pending' => (int) $used->where('status', 'pending')->sum('days'), 'remaining' => $allowance - $approved,
                ];
            });
        }

        return $result;
    }

    /** In the year somebody starts, leave that accrues is given for the months that remain. */
    private function allowance(LeaveType $type, CarbonInterface $started, int $year): int
    {
        return $type->accrues && $started->year === $year ? (int) round($type->days * (13 - $started->month) / 12) : $type->days;
    }

    /**
     * Makes a request, or changes one that nobody has decided yet.
     *
     * @param  array<string, mixed>  $data
     */
    public function request(User $user, array $data, ?LeaveRequest $current = null): LeaveRequest
    {
        $from = CarbonImmutable::parse($data['starts_on'])->startOfDay();
        $to = CarbonImmutable::parse($data['ends_on'])->startOfDay();
        $days = $this->daysOf(LeaveType::findOrFail($data['leave_type_id']), $from, $to);
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message]);

        if ($from->year !== $to->year) {
            $fail('ends_on', 'Split leave that crosses into a new year into two requests.');
        }

        if ($days === 0) {
            $fail('ends_on', 'These dates contain no working days.');
        }

        return DB::transaction(function () use ($user, $data, $from, $to, $days, $fail, $current) {
            User::lockForUpdate()->find($user->id);

            if ($current && LeaveRequest::lockForUpdate()->find($current->id)->status !== 'pending') {
                $fail('starts_on', 'This request has already been decided.');
            }

            if (LeaveRequest::where('user_id', $user->id)->whereKeyNot($current?->id)->whereIn('status', ['pending', 'approved'])
                ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->exists()) {
                $fail('starts_on', 'You already have leave in this period.');
            }

            $balance = $this->balances($user, $from->year)->firstWhere('id', (int) $data['leave_type_id']);

            // The days this request already reserved are free again.
            $own = $current && $current->leave_type_id === (int) $data['leave_type_id'] && $current->starts_on->year >= $balance['cycle_from'] && $current->starts_on->year <= $from->year ? $current->days : 0;
            $available = $balance['remaining'] - $balance['pending'] + $own;

            if ($days > $available) {
                $fail('ends_on', "This needs {$days} days but only ".max(0, $available).' are available.');
            }

            $values = [...$data, 'starts_on' => $from, 'ends_on' => $to, 'days' => $days];

            if ($current) {
                $current->update($values);

                return $current;
            }

            return LeaveRequest::create([...$values, 'user_id' => $user->id, 'status' => 'pending']);
        });
    }
}
