<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\EmployeeComponent;
use App\Models\PayComponent;
use App\Models\PayGrade;
use App\Models\PayProfile;
use App\Models\Payslip;
use App\Models\SalaryRevision;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\PayrollCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Contract, salary and recurring pay of each employee. */
class PayEmployeeController extends Controller
{
    public function index(): Response
    {
        $month = today()->startOfMonth()->toDateString();

        return Inertia::render('office/payroll/employees', [
            'employees' => User::active()->with(['department:id,name', 'payProfile.grade:id,name', 'salaries' => fn ($q) => $q->inForce($month)])->orderBy('name')->get()
                ->map(fn (User $u) => [
                    ...$u->only('id', 'name', 'job_title'), 'department' => $u->department?->name,
                    'profile' => $u->payProfile ? [...$u->payProfile->only('contract_type', 'active'), 'contract_ends_on' => $u->payProfile->contract_ends_on?->toDateString(), 'grade' => $u->payProfile->grade?->name, 'incomplete' => $u->payProfile->missingPaymentDetails()] : null,
                    'salary' => $u->salaries->first()?->basic_salary,
                ]),
        ]);
    }

    public function show(User $user): Response
    {
        $user->load('department:id,name', 'payProfile.grade.components', 'payComponents.component', 'loans.repayments');
        $profile = $user->payProfile;

        return Inertia::render('office/payroll/employee', [
            'employee' => [...$user->only('id', 'name', 'email', 'job_title'), 'department' => $user->department?->name, 'started_on' => $user->started_on?->toDateString()],
            'profile' => $profile,
            'activities' => $profile ? $profile->activities()->with('user:id,name')->latest('id')->limit(30)->get() : [],
            'salaries' => $user->salaries()->with('proposer:id,name', 'decider:id,name')->orderByDesc('effective_on')->orderByDesc('id')->get(),
            'currentSalary' => $user->salaries()->inForce(today()->startOfMonth()->toDateString())->value('basic_salary'),
            'components' => $user->payComponents,
            'allComponents' => PayComponent::where('active', true)->orderBy('name')->get(),
            'loans' => $user->loans->map(fn ($l) => [...$l->only('id', 'kind', 'amount', 'installment', 'reason', 'status'), 'balance' => $l->balance()]),
            'payslips' => Payslip::with('run:id,month,status')->where('user_id', $user->id)->latest('id')->get(['id', 'payroll_run_id', 'gross', 'net']),
            'grades' => PayGrade::orderBy('name')->get(),
            'options' => ['contracts' => PayProfile::CONTRACTS, 'tax' => PayProfile::TAX_STATUSES, 'methods' => PayProfile::METHODS],
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->notOwn($request, $user);
        $data = $request->validate([
            'pay_grade_id' => ['nullable', 'exists:pay_grades,id'], 'contract_type' => ['required', Rule::in(PayProfile::CONTRACTS)],
            'contract_starts_on' => ['required', 'date'], 'contract_ends_on' => ['nullable', 'required_if:contract_type,fixed_term', 'date', 'after_or_equal:contract_starts_on'],
            'tax_status' => ['required', Rule::in(PayProfile::TAX_STATUSES)], 'nssf' => ['required', 'boolean'], 'heslb' => ['required', 'boolean'], 'active' => ['required', 'boolean'],
            'payment_method' => ['required', Rule::in(PayProfile::METHODS)], ...array_fill_keys(PayProfile::DETAILS, ['nullable', 'string', 'max:120']),
        ]);
        $details = array_intersect_key($data, array_flip(PayProfile::DETAILS));
        $profile = PayProfile::firstOrNew(['user_id' => $user->id]);
        $new = ! $profile->exists;
        $before = $profile->details ?? [];
        $profile->fill([...array_diff_key($data, $details), 'details' => $details]);
        $changed = [...array_diff(array_keys($profile->getDirty()), ['details', 'user_id']), ...array_keys(array_diff_assoc(array_map(strval(...), $details), array_map(strval(...), $before)))];
        $profile->save();

        // Names only: the numbers themselves stay out of the log.
        if ($new || $changed) {
            $profile->record($new ? 'added the pay details' : 'changed '.implode(', ', array_map(fn ($c) => str_replace('_', ' ', $c), $changed)));
        }

        return $this->done('Pay details saved.');
    }

    public function salaries(): Response
    {
        $month = today()->startOfMonth()->toDateString();

        return Inertia::render('office/payroll/salaries', [
            'revisions' => SalaryRevision::with(['proposer:id,name', 'decider:id,name', 'user' => fn ($q) => $q->select('id', 'name', 'job_title')->with(['salaries' => fn ($q) => $q->inForce($month)])])
                ->orderByRaw("status = 'pending' desc")->latest('id')->paginate(50)
                ->through(fn (SalaryRevision $r) => [...$r->only('id', 'basic_salary', 'reason', 'status', 'user_id', 'proposed_by', 'proposer', 'decider'), 'effective_on' => $r->effective_on->toDateString(), 'user' => $r->user->only('id', 'name', 'job_title'), 'current' => $r->user->salaries->first()?->basic_salary]),
            'pending' => SalaryRevision::where('status', 'pending')->count(),
            'grades' => PayGrade::orderBy('name')->get(['id', 'name']), 'departments' => Department::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function propose(Request $request, User $user): RedirectResponse
    {
        $this->notOwn($request, $user);
        $data = $request->validate(['basic_salary' => ['required'], 'month' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'max:255']]);
        $salary = $this->money($data['basic_salary'], 'TZS', 'basic_salary');
        $profile = $user->payProfile()->with('grade')->first() ?? throw ValidationException::withMessages(['basic_salary' => 'Save the pay details of this employee first.']);

        if ($profile->grade && ! $profile->grade->covers($salary)) {
            throw ValidationException::withMessages(['basic_salary' => "The salary is outside the range of grade {$profile->grade->name}."]);
        }

        SalaryRevision::create(['user_id' => $user->id, 'basic_salary' => $salary, 'effective_on' => "{$data['month']}-01", 'reason' => $data['reason'], 'status' => 'pending', 'proposed_by' => $request->user()->id]);
        $this->tellApprovers($request->user(), 1);

        return $this->done('Salary sent for approval.');
    }

    /** One raise for many people. Every new salary still waits for approval. */
    public function review(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'percent' => ['required', 'numeric', 'between:0.01,100'], 'month' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'max:255'],
            'pay_grade_id' => ['nullable', 'exists:pay_grades,id'], 'department_id' => ['nullable', 'exists:departments,id'],
        ]);
        $by = $request->user();
        $profiles = PayProfile::with(['grade', 'user.salaries' => fn ($q) => $q->inForce("{$data['month']}-01")])->where('active', true)->where('user_id', '!=', $by->id)
            ->when($data['pay_grade_id'] ?? null, fn ($q, $id) => $q->where('pay_grade_id', $id))
            ->whereHas('user', fn ($q) => $q->active()->when($data['department_id'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
                ->whereDoesntHave('salaries', fn ($q) => $q->where('status', 'pending')))->get();
        [$made, $skipped] = [0, 0];

        DB::transaction(function () use ($profiles, $data, $by, &$made, &$skipped) {
            foreach ($profiles as $profile) {
                $now = $profile->user->salaries->first()?->basic_salary;
                $salary = $now ? $now + PayrollCalculator::share($now, (int) round($data['percent'] * 100)) : 0;

                if (! $now || ($profile->grade && ! $profile->grade->covers($salary))) {
                    $skipped++;

                    continue;
                }

                SalaryRevision::create(['user_id' => $profile->user_id, 'basic_salary' => $salary, 'effective_on' => "{$data['month']}-01", 'reason' => $data['reason'], 'status' => 'pending', 'proposed_by' => $by->id]);
                $made++;
            }
        });

        if ($made === 0) {
            throw ValidationException::withMessages(['percent' => 'No salary could be raised. People without a salary, or whose new salary is above their grade, are left out.']);
        }

        $this->tellApprovers($by, $made);

        return $this->done("{$made} salaries sent for approval, {$skipped} left out (no salary, or above the grade).");
    }

    public function decide(Request $request): RedirectResponse
    {
        $data = $request->validate(['id' => ['nullable', 'integer'], 'all' => ['nullable', 'boolean'], 'approve' => ['required', 'boolean']]);
        $by = $request->user();
        // Nobody decides on a salary they proposed, or on their own.
        $count = SalaryRevision::where('status', 'pending')->where('proposed_by', '!=', $by->id)->where('user_id', '!=', $by->id)
            ->when(! ($data['all'] ?? false), fn ($q) => $q->whereKey($data['id'] ?? 0))
            ->update(['status' => $data['approve'] ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now()]);

        if ($count === 0) {
            throw ValidationException::withMessages(['decision' => 'Nothing was decided. Somebody else must decide on a salary you proposed, and on your own.']);
        }

        return $this->done($data['approve'] ? "{$count} approved." : "{$count} rejected.");
    }

    /** Only while it waits. Decided salaries are the history. */
    public function withdraw(SalaryRevision $revision): RedirectResponse
    {
        abort_unless(SalaryRevision::whereKey($revision->id)->where('status', 'pending')->delete(), 422, 'This salary has already been decided.');

        return $this->done('Proposal removed.');
    }

    public function storeComponent(Request $request, User $user): RedirectResponse
    {
        $this->notOwn($request, $user);
        $data = $this->component($request, $user);
        $user->payComponents()->create($data);

        return $this->done('Added.');
    }

    public function updateComponent(Request $request, User $user, EmployeeComponent $component): RedirectResponse
    {
        $this->notOwn($request, $user);
        abort_unless($component->user_id === $user->id, 404);
        $component->update($this->component($request, $user, $component));

        return $this->done('Changed.');
    }

    public function destroyComponent(Request $request, User $user, EmployeeComponent $component): RedirectResponse
    {
        $this->notOwn($request, $user);
        abort_unless($component->user_id === $user->id, 404);
        $component->delete();

        return $this->done('Removed.');
    }

    private function component(Request $request, User $user, ?EmployeeComponent $current = null): array
    {
        $data = $request->validate([
            'pay_component_id' => ['required', 'exists:pay_components,id'], 'value' => ['nullable'],
            'starts_on' => ['required', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        $component = PayComponent::find($data['pay_component_id']);
        $data['value'] = PayStructureController::value($data['value'] ?? null, $component->calculation);

        $overlaps = $user->payComponents()->where('pay_component_id', $component->id)->when($current, fn ($q) => $q->whereKeyNot($current->id))
            ->when($data['ends_on'] ?? null, fn ($q, $end) => $q->whereDate('starts_on', '<=', $end))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $data['starts_on']))->exists();

        if ($overlaps) {
            throw ValidationException::withMessages(['pay_component_id' => 'This employee already has it in that period.']);
        }

        return $data;
    }

    private function notOwn(Request $request, User $user): void
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['pay' => 'Somebody else must change your own pay.']);
        }
    }

    private function tellApprovers(User $by, int $count): void
    {
        Notification::send(User::active()->permission('payroll.approve')->whereKeyNot($by->id)->get(), new OfficeNotification(
            'Salaries need approval', "{$by->name} proposed {$count} new ".($count === 1 ? 'salary.' : 'salaries.'), '/office/payroll/salaries', mail: true));
    }
}
