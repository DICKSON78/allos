<?php

namespace App\Services;

use App\Models\Holiday;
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

        return LeaveType::orderBy('name')->get()->map(function (LeaveType $type) use ($used) {
            $of = fn (string $status) => (int) $used->where('leave_type_id', $type->id)->where('status', $status)->sum('days');

            return [
                'id' => $type->id, 'name' => $type->name, 'paid' => $type->paid, 'allowance' => $type->days_per_year,
                'approved' => $of('approved'), 'pending' => $of('pending'),
                'remaining' => $type->days_per_year - $of('approved'),
            ];
        });
    }

    /** @param array<string, mixed> $data */
    public function request(User $user, array $data): LeaveRequest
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

        return DB::transaction(function () use ($user, $data, $from, $to, $days, $fail) {
            User::lockForUpdate()->find($user->id);

            if (LeaveRequest::where('user_id', $user->id)->whereIn('status', ['pending', 'approved'])
                ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->exists()) {
                $fail('starts_on', 'You already have leave in this period.');
            }

            $balance = $this->balances($user, $from->year)->firstWhere('id', (int) $data['leave_type_id']);

            if ($days > $balance['remaining'] - $balance['pending']) {
                $fail('ends_on', "This needs {$days} days but only ".max(0, $balance['remaining'] - $balance['pending']).' are available.');
            }

            return LeaveRequest::create([...$data, 'starts_on' => $from, 'ends_on' => $to, 'user_id' => $user->id, 'days' => $days, 'status' => 'pending']);
        });
    }
}
