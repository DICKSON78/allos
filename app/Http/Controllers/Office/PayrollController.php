<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Loan;
use App\Models\PayProfile;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryRevision;
use App\Models\Setting;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\PayrollService;
use App\Support\Csv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Monthly payroll, payslips, returns and rates. */
class PayrollController extends Controller
{
    private const EXPORTS = ['register', 'payments', 'paye', 'nssf', 'wcf', 'heslb'];

    public function __construct(private PayrollService $payroll) {}

    public function index(Request $request): Response
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']])['year'] ?? now()->year);
        $latest = PayrollRun::latest('month')->first();

        return Inertia::render('office/payroll/index', [
            'year' => $year,
            'runs' => $this->withTotals(PayrollRun::with('preparer:id,name', 'approver:id,name')->whereYear('month', $year)->orderByDesc('month'))->get()->makeHidden(['rates', 'warnings']),
            'nextMonth' => ($latest ? $latest->month->addMonth() : today()->startOfMonth())->format('Y-m'),
            'setup' => [
                'without_pay_details' => User::active()->whereDoesntHave('payProfile')->count(),
                'on_payroll' => PayProfile::where('active', true)->count(),
                'salaries_waiting' => SalaryRevision::where('status', 'pending')->count(),
                'loans_waiting' => Loan::where('status', 'pending')->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];

        if (PayrollRun::whereDate('month', "{$month}-01")->exists()) {
            throw ValidationException::withMessages(['month' => 'There is already a payroll for this month.']);
        }

        if ($open = PayrollRun::whereIn('status', ['draft', 'submitted'])->first()) {
            throw ValidationException::withMessages(['month' => "Finish the payroll for {$open->title()} first."]);
        }

        if (PayrollRun::whereDate('month', '>', "{$month}-01")->exists()) {
            throw ValidationException::withMessages(['month' => 'A later month already has a payroll.']);
        }

        $run = PayrollRun::create(['month' => "{$month}-01", 'status' => 'draft', 'prepared_by' => $request->user()->id]);
        $run->record('started the payroll');
        $this->payroll->calculate($run);

        return $this->done('Payroll calculated.', "/office/payroll/runs/{$run->id}");
    }

    public function show(PayrollRun $run): Response
    {
        return Inertia::render('office/payroll/run', [
            'run' => $this->withTotals(PayrollRun::whereKey($run->id)->with('preparer:id,name', 'approver:id,name', 'activities.user:id,name'))->sole(),
            'payslips' => $run->payslips()->orderBy('name')->get(['id', 'user_id', 'name', 'job_title', 'department', 'lines', ...Payslip::AMOUNTS]),
            'adjustments' => PayrollAdjustment::with('user:id,name')->whereDate('month', $run->month)->latest('id')->get(),
            'employees' => $this->employees(),
            'exports' => self::EXPORTS,
            'accounts' => Account::choices(),
        ]);
    }

    public function calculate(PayrollRun $run): RedirectResponse
    {
        $this->payroll->calculate($run);

        return $this->done('Payroll calculated.');
    }

    public function submit(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->submit($run, $request->user());

        return $this->done('Sent for approval.');
    }

    public function decide(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->payroll->decide($run, $request->user(), (bool) $data['approve'], $data['comment'] ?? null);

        return $this->done('Decision saved.');
    }

    public function reopen(PayrollRun $run): RedirectResponse
    {
        $this->payroll->reopen($run);

        return $this->done('The payroll is a draft again.');
    }

    public function pay(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->payroll->pay($run, $request->validate(['paid_on' => ['required', 'date', 'before_or_equal:today'], 'payment_reference' => ['nullable', 'string', 'max:255'], ...LedgerService::rules()]));

        return $this->done('Salaries marked as paid. Everyone can see their payslip now.');
    }

    public function destroy(PayrollRun $run): RedirectResponse
    {
        abort_unless($run->status === 'draft', 422, 'Only a draft can be deleted.');
        $run->activities()->delete();
        $run->delete();

        return $this->done('Draft deleted.', '/office/payroll');
    }

    public function storeAdjustment(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $this->adjustment($request, $run);
        $users = $data['user_ids'];
        unset($data['user_ids']);

        foreach ($users as $id) {
            PayrollAdjustment::create([...$data, 'user_id' => $id, 'month' => $run->month, 'created_by' => $request->user()->id]);
        }

        $this->payroll->calculate($run);

        return $this->done('Added, and the payroll is calculated again.');
    }

    public function updateAdjustment(Request $request, PayrollRun $run, PayrollAdjustment $adjustment): RedirectResponse
    {
        $data = $this->adjustment($request, $run, $adjustment);
        unset($data['user_ids']);
        $adjustment->update($data);
        $this->payroll->calculate($run);

        return $this->done('Changed, and the payroll is calculated again.');
    }

    public function destroyAdjustment(Request $request, PayrollRun $run, PayrollAdjustment $adjustment): RedirectResponse
    {
        $this->ownsAdjustment($request, $run, $adjustment);
        $adjustment->delete();
        $this->payroll->calculate($run);

        return $this->done('Removed, and the payroll is calculated again.');
    }

    public function payslip(Payslip $payslip): Response
    {
        return Inertia::render('office/payroll/payslip', ['payslip' => [...$payslip->load('run:id,month,status,paid_on')->toArray(), 'details' => $payslip->details]]);
    }

    /** People open their own payslip once it is paid. Everyone else needs access to the payroll. */
    public function payslipPdf(Request $request, Payslip $payslip): \Illuminate\Http\Response
    {
        $own = $payslip->user_id === $request->user()->id && $payslip->run->status === 'paid';
        abort_unless($own || $request->user()->can('payroll.view'), 403);

        return Pdf::loadView('pdf.payslip', ['slip' => $payslip, 'run' => $payslip->run, 'company' => Setting::company()])
            ->download("payslip-{$payslip->run->month->format('Y-m')}-{$payslip->user_id}.pdf");
    }

    public function mine(Request $request): Response
    {
        $user = $request->user()->load('payProfile.grade:id,name');
        $profile = $user->payProfile;

        return Inertia::render('office/my-pay', [
            'profile' => $profile ? [...$profile->only('contract_type', 'payment_method', 'tax_status'), 'contract_starts_on' => $profile->contract_starts_on->toDateString(), 'contract_ends_on' => $profile->contract_ends_on?->toDateString(), 'grade' => $profile->grade?->name, 'details' => $profile->details] : null,
            'salary' => $user->salaries()->inForce(today()->startOfMonth()->toDateString())->value('basic_salary'),
            'payslips' => PayrollService::visiblePayslips($user),
        ]);
    }

    public function rates(): Response
    {
        return Inertia::render('office/payroll/rates', ['rates' => PayrollService::rates()]);
    }

    public function updateRates(Request $request): RedirectResponse
    {
        $percent = ['required', 'numeric', 'between:0,100'];
        $data = $request->validate([
            'paye_bands' => ['required', 'array', 'min:1', 'max:12'], 'paye_bands.*.over' => ['required', 'integer', 'min:0'], 'paye_bands.*.rate' => $percent,
            ...array_fill_keys(['non_resident', 'secondary', 'nssf_employee', 'nssf_employer', 'wcf', 'sdl', 'heslb'], $percent),
            'heslb_base' => ['required', Rule::in(['basic', 'gross'])], 'sdl_min_employees' => ['required', 'integer', 'between:0,1000'],
            ...array_fill_keys(['overtime_normal', 'overtime_rest_day', 'overtime_night'], ['required', 'numeric', 'between:1,5']),
            'hours_per_month' => ['required', 'integer', 'between:1,400'],
        ]);
        $bands = array_map(fn ($b) => ['over' => (int) $b['over'], 'rate' => (int) round($b['rate'] * 100)], $data['paye_bands']);

        foreach ($bands as $i => $band) {
            if ($band['over'] !== 0 && $i === 0 || $i > 0 && $band['over'] <= $bands[$i - 1]['over']) {
                throw ValidationException::withMessages(['paye_bands' => 'The first band starts at 0 and every next one is higher.']);
            }
        }

        foreach (['non_resident', 'secondary', 'nssf_employee', 'nssf_employer', 'wcf', 'sdl', 'heslb'] as $key) {
            $data[$key] = (int) round($data[$key] * 100);
        }

        foreach (['overtime_normal', 'overtime_rest_day', 'overtime_night'] as $key) {
            $data[$key] = (int) round($data[$key] * 10000);
        }

        $rates = [...$data, 'paye_bands' => $bands, 'sdl_min_employees' => (int) $data['sdl_min_employees'], 'hours_per_month' => (int) $data['hours_per_month']];
        Setting::put(['payroll' => json_encode($rates)]);

        return $this->done('Rates saved. Calculate open payrolls again to use them.');
    }

    public function export(PayrollRun $run, string $report): StreamedResponse
    {
        abort_unless(in_array($report, self::EXPORTS, true), 404);
        abort_unless($report === 'register' || in_array($run->status, ['approved', 'paid'], true), 422, 'Approve the payroll first.');
        $slips = $run->payslips()->orderBy('name')->get();
        $d = fn (Payslip $p, string $key) => $p->details[$key] ?? '';
        [$head, $rows] = match ($report) {
            'register' => [['Employee', 'Department', 'Days paid', 'Basic', 'Gross', 'Taxable', 'PAYE', 'NSSF employee', 'HESLB', 'Other deductions', 'Net', 'NSSF employer', 'WCF'],
                $slips->map(fn ($p) => [$p->name, $p->department, $p->days_paid, $p->basic, $p->gross, $p->taxable, $p->paye, $p->nssf_employee, $p->heslb, $p->other_deductions, $p->net, $p->nssf_employer, $p->wcf])],
            'payments' => [['Employee', 'Method', 'Bank', 'Branch', 'Account name', 'Account number', 'Mobile number', 'Amount (TZS)', 'Reference'],
                $slips->where('net', '>', 0)->map(fn ($p) => [$p->name, $p->payment_method, $d($p, 'bank_name'), $d($p, 'bank_branch'), $d($p, 'account_name') ?: $p->name, $d($p, 'account_number'), $d($p, 'mobile_number'), $p->net, 'Salary '.$run->month->format('M Y')])],
            'paye' => [['Employee', 'TIN', 'Tax status', 'Basic', 'Gross', 'NSSF employee', 'Taxable', 'PAYE'],
                $slips->map(fn ($p) => [$p->name, $d($p, 'tin'), $p->tax_status, $p->basic, $p->gross, $p->nssf_employee, $p->taxable, $p->paye])],
            'nssf' => [['Employee', 'NSSF number', 'Pay counted', 'Employee', 'Employer', 'Total'],
                $slips->filter(fn ($p) => $p->nssf_employee + $p->nssf_employer > 0)->map(fn ($p) => [$p->name, $d($p, 'nssf_number'), $p->pensionable, $p->nssf_employee, $p->nssf_employer, $p->nssf_employee + $p->nssf_employer])],
            'wcf' => [['Employee', 'Gross', 'WCF'], $slips->map(fn ($p) => [$p->name, $p->gross, $p->wcf])],
            'heslb' => [['Employee', 'HESLB number', 'Basic', 'Gross', 'Deducted'],
                $slips->where('heslb', '>', 0)->map(fn ($p) => [$p->name, $d($p, 'heslb_number'), $p->basic, $p->gross, $p->heslb])],
        };

        return Csv::download("{$report}-{$run->month->format('Y-m')}", $head, $rows);
    }

    /** One line per employee with the totals of a year. */
    public function annual(int $year): StreamedResponse
    {
        $sums = collect(['basic', 'gross', 'taxable', 'paye', 'nssf_employee', 'nssf_employer', 'heslb', 'other_deductions', 'net']);
        $rows = Payslip::with('user:id,name')->whereHas('run', fn ($q) => $q->where('status', 'paid')->whereYear('month', $year))->get()->groupBy('user_id')
            ->map(fn ($slips) => [$slips->last()->user->name, $slips->last()->details['tin'] ?? '', $slips->count(), ...$sums->map(fn ($k) => $slips->sum($k))])->sortBy(0);

        return Csv::download("payroll-{$year}", ['Employee', 'TIN', 'Months', 'Basic', 'Gross', 'Taxable', 'PAYE', 'NSSF employee', 'NSSF employer', 'HESLB', 'Other deductions', 'Net'], $rows);
    }

    private function withTotals($query)
    {
        foreach (Payslip::AMOUNTS as $column) {
            $query->withSum("payslips as {$column}", $column);
        }

        return $query->withCount('payslips')->withCasts(array_fill_keys(Payslip::AMOUNTS, 'integer'));
    }

    private function employees()
    {
        return User::active()->whereHas('payProfile', fn ($q) => $q->where('active', true))->orderBy('name')->get(['id', 'name']);
    }

    private function adjustment(Request $request, PayrollRun $run, ?PayrollAdjustment $adjustment = null): array
    {
        $data = $request->validate([
            'user_ids' => [$adjustment ? 'exclude' : 'required', 'array', 'min:1'], 'user_ids.*' => ['integer', Rule::in($this->employees()->pluck('id'))],
            'kind' => ['required', Rule::in(['earning', 'deduction'])], 'name' => ['required', 'string', 'max:255'], 'amount' => ['required'],
            'taxable' => ['required', 'boolean'], 'pensionable' => ['required', 'boolean'],
        ]);
        $data['amount'] = $this->money($data['amount'], 'TZS', 'amount');
        $adjustment ? $this->ownsAdjustment($request, $run, $adjustment) : $this->notOwnPay($request, $data['user_ids'], 'user_ids');
        abort_unless($run->status === 'draft', 422, 'Only a draft can be changed.');

        return [...$data, 'user_ids' => $data['user_ids'] ?? []];
    }

    private function ownsAdjustment(Request $request, PayrollRun $run, PayrollAdjustment $adjustment): void
    {
        abort_unless($adjustment->month->eq($run->month), 404);
        abort_unless($run->status === 'draft', 422, 'Only a draft can be changed.');
        $this->notOwnPay($request, [$adjustment->user_id], 'amount');
    }

    private function notOwnPay(Request $request, array $ids, string $field): void
    {
        if (in_array($request->user()->id, array_map(intval(...), $ids), true)) {
            throw ValidationException::withMessages([$field => 'Somebody else must change your own pay.']);
        }
    }
}
