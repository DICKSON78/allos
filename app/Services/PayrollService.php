<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\Overtime;
use App\Models\PayComponent;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/** Collects what each employee is owed for a month and moves the payroll from draft to paid. */
class PayrollService
{
    public function __construct(private LeaveService $leave, private AttendanceService $attendance, private LedgerService $ledger) {}

    /** @return array<string, mixed> */
    public static function rates(): array
    {
        $saved = json_decode((string) Setting::whereKey('payroll')->value('value'), true);

        return [...config('payroll'), ...(is_array($saved) ? $saved : [])];
    }

    /** Rebuilds every payslip of a draft from the current records. */
    public function calculate(PayrollRun $run): void
    {
        DB::transaction(function () use ($run) {
            $this->lock($run, 'draft');
            $rates = self::rates();
            $calculator = new PayrollCalculator($rates);
            $month = CarbonImmutable::parse($run->month);
            $end = $month->endOfMonth()->startOfDay();
            $warnings = [];
            $run->payslips()->delete();

            $users = User::with([
                'department:id,name', 'payProfile.grade.components', 'payComponents.component',
                'salaries' => fn ($q) => $q->inForce($month->toDateString()),
                'loans' => fn ($q) => $q->where('status', 'active')->whereDate('starts_on', '<=', $end)->with('repayments')->oldest('id'),
            ])->where(fn ($q) => $q->whereNull('deactivated_at')->orWhereDate('deactivated_at', '>=', $month))->orderBy('name')->get();
            $adjustments = PayrollAdjustment::whereDate('month', $month)->get()->groupBy('user_id');
            $overtime = Overtime::where('status', 'approved')->whereNull('payslip_id')->whereDate('worked_on', '<=', $end)->orderBy('worked_on')->get()->groupBy('user_id');
            $unpaid = LeaveRequest::with('type')->where('status', 'approved')->whereHas('type', fn ($q) => $q->where('pay_percent', '<', 100))
                ->whereDate('starts_on', '<=', $end)->whereDate('ends_on', '>=', $month)->get()->groupBy('user_id');

            $attended = $this->attendance->month($users, $month);

            foreach ($users as $user) {
                $profile = $user->payProfile;

                if (! $profile || ! $profile->active) {
                    if (! $profile && ! $user->deactivated_at) {
                        $warnings[] = $this->warning($user, 'Has no pay details, so there is no payslip.');
                    }

                    continue;
                }

                $from = $profile->contract_starts_on->max($month);
                $last = collect([$end, $profile->contract_ends_on, $user->deactivated_at?->startOfDay()])->filter()->min();

                if ($from > $last) {
                    if (! $user->deactivated_at && $profile->contract_ends_on?->lt($month)) {
                        $warnings[] = $this->warning($user, 'The contract has ended, so there is no payslip.');
                    }

                    continue;
                }

                if (! $salary = $user->salaries->first()) {
                    $warnings[] = $this->warning($user, 'Has no approved salary for this month, so there is no payslip.');

                    continue;
                }

                $daysInMonth = $this->leave->workingDays($month, $end);
                $days = $this->leave->workingDays($from, $last);
                $full = (int) $salary->basic_salary;
                $basic = PayrollCalculator::prorate($full, $days, $daysInMonth);
                [$earnings, $deductions] = $this->components($user, $basic, $month, $end, $days, $daysInMonth);

                foreach ($unpaid->get($user->id, collect())->groupBy(fn (LeaveRequest $l) => $l->type->pay_percent) as $percent => $requests) {
                    // The salary is divided over working days, so only those are taken off, also for leave counted in calendar days.
                    $absent = (int) $requests->sum(function (LeaveRequest $l) use ($from, $last) {
                        [$first, $until] = [max($l->starts_on, $from), min($l->ends_on, $last)];

                        return $first > $until ? 0 : ($l->type->calendar_days ? $this->leave->workingDays($first, $until) : $this->leave->leaveDays($first, $until));
                    });

                    if ($absent > 0) {
                        $cut = PayrollCalculator::share(min($basic, PayrollCalculator::prorate($full, $absent, $daysInMonth)), (100 - $percent) * 100);
                        $earnings[] = ['name' => $percent ? "Leave at {$percent}% pay ({$absent} days)" : "Unpaid leave ({$absent} days)", 'amount' => -$cut, 'taxable' => true, 'pensionable' => true];
                    }
                }

                $extra = $overtime->get($user->id, collect());

                foreach ($extra->groupBy('kind') as $kind => $entries) {
                    $minutes = (int) $entries->sum('minutes');
                    $earnings[] = ['name' => 'Overtime, '.str_replace('_', ' ', $kind).' ('.round($minutes / 60, 2).' h)', 'amount' => $calculator->overtime($full, $minutes, $kind), 'taxable' => true, 'pensionable' => true];
                }

                foreach ($adjustments->get($user->id, collect()) as $a) {
                    if ($a->kind === 'earning') {
                        $earnings[] = $a->only('name', 'amount', 'taxable', 'pensionable');
                    } else {
                        $deductions[] = ['name' => $a->name, 'amount' => $a->amount, 'before_tax' => false];
                    }
                }

                // Only for people who use the attendance at all. Whether to take money off is a decision for HR.
                $totals = $attended[$user->id]['totals'];

                if ($totals['present'] > 0 && $totals['absent'] > 0) {
                    $warnings[] = $this->warning($user, "Was absent without leave: {$totals['absent']} days. Add a deduction if the salary should be lower.");
                }

                $loans = $user->loans->map(fn (Loan $l) => ['loan_id' => $l->id, 'name' => $l->approvalLabel().' repayment', 'amount' => min((int) $l->installment, $l->balance())])->filter(fn ($l) => $l['amount'] > 0)->values()->all();
                $result = $calculator->payslip(['basic' => $basic, ...$profile->only('tax_status', 'nssf', 'heslb')], $earnings, $deductions, $loans);

                if ($result['net'] < 0) {
                    $warnings[] = $this->warning($user, 'Deductions are more than the pay.', blocks: true);
                } elseif ($profile->missingPaymentDetails()) {
                    $warnings[] = $this->warning($user, 'The bank account or mobile number is missing.');
                }

                if (array_sum(array_column($loans, 'amount')) > collect($result['lines'])->whereNotNull('loan_id')->sum('amount')) {
                    $warnings[] = $this->warning($user, 'The pay is too low for the full loan repayment, so less is taken.');
                }

                $slip = $run->payslips()->create([
                    ...$result, 'user_id' => $user->id, 'name' => $user->name, 'job_title' => $user->job_title, 'department' => $user->department?->name,
                    'tax_status' => $profile->tax_status, 'days_paid' => $days, 'days_in_month' => $daysInMonth,
                    'payment_method' => $profile->payment_method, 'details' => $profile->details,
                ]);
                Overtime::whereKey($extra->pluck('id'))->update(['payslip_id' => $slip->id]);
            }

            $slips = $run->payslips();
            $sdl = $slips->count() >= $rates['sdl_min_employees'] ? PayrollCalculator::share((int) $slips->sum('gross'), $rates['sdl']) : 0;
            $run->update(['rates' => $rates, 'warnings' => $warnings, 'sdl' => $sdl, 'calculated_at' => now()]);
        });
    }

    /** Sends the payroll for approval, but only when the figures on the screen are still right. */
    public function submit(PayrollRun $run, User $by): void
    {
        $before = $this->fingerprint($run);
        $this->calculate($run);

        if ($before !== $this->fingerprint($run)) {
            throw ValidationException::withMessages(['run' => 'Something changed since the last calculation. The payroll is up to date now: check it and submit again.']);
        }

        if ($run->payslips()->doesntExist()) {
            throw ValidationException::withMessages(['run' => 'There are no payslips to submit.']);
        }

        if (collect($run->warnings)->contains('blocks', true)) {
            throw ValidationException::withMessages(['run' => 'Fix the payslips where deductions are more than the pay first.']);
        }

        $run->update(['status' => 'submitted', 'submitted_at' => now(), 'prepared_by' => $by->id, 'note' => null]);
        $run->record('submitted the payroll for approval');
        Notification::send(User::active()->permission('payroll.approve')->whereKeyNot($by->id)->get(), new OfficeNotification(
            'Payroll needs approval', "{$by->name} submitted the payroll for {$run->title()}.", "/office/payroll/runs/{$run->id}", mail: true));
    }

    public function decide(PayrollRun $run, User $by, bool $approve, ?string $note): void
    {
        if ($run->prepared_by === $by->id) {
            throw ValidationException::withMessages(['run' => 'Somebody else must approve a payroll you prepared.']);
        }

        DB::transaction(function () use ($run, $by, $approve, $note) {
            $this->lock($run, 'submitted');

            if (! $approve) {
                $run->update(['status' => 'draft', 'submitted_at' => null, 'note' => $note]);
                $run->record('sent the payroll back');

                return;
            }

            foreach ($run->payslips as $slip) {
                foreach (collect($slip->lines)->whereNotNull('loan_id') as $line) {
                    $loan = Loan::lockForUpdate()->findOrFail($line['loan_id'])->load('repayments');

                    if ($loan->status !== 'active' || $loan->balance() < $line['amount']) {
                        throw ValidationException::withMessages(['run' => "The loan of {$slip->name} changed. Send the payroll back and calculate it again."]);
                    }

                    $loan->repayments()->create(['payslip_id' => $slip->id, 'amount' => $line['amount'], 'paid_on' => $run->month->endOfMonth(), 'recorded_by' => $by->id]);
                    $this->settle($loan);
                }
            }

            $run->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(), 'note' => $note]);
            $run->record('approved the payroll');
        });

        User::find($run->prepared_by)?->notify(new OfficeNotification(
            $approve ? 'Payroll approved' : 'Payroll sent back', trim("{$run->title()}. {$note}"), "/office/payroll/runs/{$run->id}", mail: true));
    }

    /** Undoes an approval while no money has been sent. */
    public function reopen(PayrollRun $run): void
    {
        DB::transaction(function () use ($run) {
            $this->lock($run, 'approved');
            $repayments = LoanRepayment::whereIn('payslip_id', $run->payslips()->select('id'));
            $loans = Loan::whereKey((clone $repayments)->pluck('loan_id'))->get();
            $repayments->delete();
            $loans->each(fn (Loan $l) => $this->settle($l));
            $run->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'submitted_at' => null]);
            $run->record('reopened the payroll');
        });
    }

    /** @param array{paid_on: string, payment_reference?: string|null} $data */
    public function pay(PayrollRun $run, array $data): void
    {
        DB::transaction(function () use ($run, $data) {
            $this->lock($run, 'approved');
            $run->update([...Arr::except($data, ['account_id', 'account_amount']), 'status' => 'paid']);
            $this->ledger->pay($run, -(int) $run->payslips()->sum('net'), 'TZS', $data, 'paid_on', 'salaries', "Salaries {$run->title()}", $data['payment_reference'] ?? null);
            $run->record('marked the salaries as paid');
        });
        Notification::send(User::active()->whereIn('id', $run->payslips()->select('user_id'))->get(), new OfficeNotification(
            "Your payslip for {$run->title()} is ready", 'Sign in to see or download it.', '/office/my-pay', mail: true));
    }

    public function settle(Loan $loan): void
    {
        if (in_array($loan->status, ['active', 'completed'], true)) {
            $loan->load('repayments');
            $loan->update(['status' => $loan->balance() > 0 ? 'active' : 'completed']);
        }
    }

    /** The recurring parts: what the grade gives, unless the employee has their own amount. */
    private function components(User $user, int $basic, CarbonImmutable $month, CarbonImmutable $end, int $days, int $daysInMonth): array
    {
        $own = $user->payComponents->filter(fn ($c) => $c->starts_on <= $end && (! $c->ends_on || $c->ends_on >= $month))->keyBy('pay_component_id');
        $rows = $own->toBase()->map(fn ($c) => [$c->component, $c->value])
            ->union(collect($user->payProfile->grade?->components?->all())->keyBy('id')->map(fn (PayComponent $c) => [$c, $c->pivot->value]));
        [$earnings, $deductions] = [[], []];

        foreach ($rows->sortBy(fn ($r) => $r[0]->name) as [$component, $value]) {
            $amount = $component->amount($value === null ? null : (int) $value, $basic);

            if ($component->calculation === 'fixed' && $component->kind === 'allowance') {
                $amount = PayrollCalculator::prorate($amount, $days, $daysInMonth);
            }

            if (! $component->active || $amount === 0) {
                continue;
            }

            if ($component->kind === 'allowance') {
                $earnings[] = ['name' => $component->name, 'amount' => $amount, 'taxable' => $component->taxable, 'pensionable' => $component->pensionable];
            } else {
                $deductions[] = ['name' => $component->name, 'amount' => $amount, 'before_tax' => $component->before_tax];
            }
        }

        return [$earnings, $deductions];
    }

    /** @return array{user_id: int, name: string, message: string, blocks: bool} */
    private function warning(User $user, string $message, bool $blocks = false): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'message' => $message, 'blocks' => $blocks];
    }

    private function lock(PayrollRun $run, string $status): void
    {
        $run->setRawAttributes(PayrollRun::lockForUpdate()->findOrFail($run->id)->getAttributes(), sync: true);

        if ($run->status !== $status) {
            throw ValidationException::withMessages(['run' => "This payroll is {$run->status}, so that is not possible now."]);
        }
    }

    private function fingerprint(PayrollRun $run): string
    {
        return $run->payslips()->orderBy('user_id')->get()->map(fn (Payslip $p) => [$p->only('user_id', 'lines', 'payment_method', 'details', ...Payslip::AMOUNTS)])->toJson();
    }

    /** @return Collection<int, Payslip> */
    public static function visiblePayslips(User $user): Collection
    {
        return Payslip::with('run:id,month,status,paid_on')->where('user_id', $user->id)->whereHas('run', fn ($q) => $q->where('status', 'paid'))->latest('id')->get();
    }
}
