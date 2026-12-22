<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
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

    /** @return Collection<int, array<string, mixed>> */
    public function balances(User $user, int $year): Collection
    {
        $used = LeaveRequest::where('user_id', $user->id)->whereYear('starts_on', $year)->whereIn('status', ['approved', 'pending'])
            ->selectRaw('leave_type_id, status, sum(days) as days')->groupBy('leave_type_id', 'status')->get();

        $extra = LeaveAdjustment::where('user_id', $user->id)->where('year', $year)->selectRaw('leave_type_id, sum(days) as days')->groupBy('leave_type_id')->pluck('days', 'leave_type_id');

        return LeaveType::orderBy('name')->get()->map(function (LeaveType $type) use ($used, $extra) {
            $of = fn (string $status) => (int) $used->where('leave_type_id', $type->id)->where('status', $status)->sum('days');

            return [
                'id' => $type->id, 'name' => $type->name, 'paid' => $type->paid, 'allowance' => $type->days_per_year + (int) ($extra[$type->id] ?? 0),
                'approved' => $of('approved'), 'pending' => $of('pending'),
                'remaining' => $type->days_per_year + (int) ($extra[$type->id] ?? 0) - $of('approved'),
            ];
        });
    }

    /**
     * Days left of every type for each active employee.
     *
     * @return Collection<int, array{id: int, name: string, left: array<int, int>}>
     */
    public function team(int $year): Collection
    {
        $key = fn ($r) => "{$r->user_id}-{$r->leave_type_id}";
        $sum = fn ($query) => $query->selectRaw('user_id, leave_type_id, sum(days) as days')->groupBy('user_id', 'leave_type_id')->get()->keyBy($key)->map(fn ($r) => (int) $r->days);
        $used = $sum(LeaveRequest::whereYear('starts_on', $year)->where('status', 'approved'));
        $extra = $sum(LeaveAdjustment::where('year', $year));
        $types = LeaveType::all();

        return User::active()->orderBy('name')->get(['id', 'name'])->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name,
            'left' => $types->mapWithKeys(fn ($t) => [$t->id => $t->days_per_year + ($extra["{$u->id}-{$t->id}"] ?? 0) - ($used["{$u->id}-{$t->id}"] ?? 0)])->all(),
        ]);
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
        $days = $this->leaveDays($from, $to);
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
            $own = $current && $current->leave_type_id === (int) $data['leave_type_id'] && $current->starts_on->year === $from->year ? $current->days : 0;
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
