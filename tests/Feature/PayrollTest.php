<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Loan;
use App\Models\Overtime;
use App\Models\PayComponent;
use App\Models\PayGrade;
use App\Models\PayProfile;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryRevision;
use App\Models\User;
use App\Services\FinanceReport;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-27 10:00');
        [$this->finance, $this->director] = [$this->person('Finance'), $this->person('Director')];
    }

    private function details(array $changes = []): array
    {
        return ['contract_type' => 'permanent', 'contract_starts_on' => '2026-01-01', 'tax_status' => 'resident', 'nssf' => true, 'heslb' => false, 'active' => true, 'payment_method' => 'bank', 'bank_name' => 'CRDB', 'account_number' => '0150123456789', ...$changes];
    }

    private function employee(int $salary, array $details = []): User
    {
        $user = $this->person();
        $this->actingAs($this->finance)->put("/office/payroll/employees/{$user->id}", $this->details($details))->assertSessionHasNoErrors();
        $this->post("/office/payroll/employees/{$user->id}/salaries", ['basic_salary' => (string) $salary, 'month' => '2026-01', 'reason' => 'Contract'])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post('/office/payroll/salaries/decide', ['all' => true, 'approve' => true])->assertSessionHasNoErrors();

        return $user;
    }

    private function start(string $month = '2026-11'): PayrollRun
    {
        $this->actingAs($this->finance)->post('/office/payroll/runs', ['month' => $month])->assertSessionHasNoErrors()->assertRedirect();

        return PayrollRun::whereDate('month', "{$month}-01")->sole();
    }

    private function slip(User $user): Payslip
    {
        return Payslip::where('user_id', $user->id)->latest('id')->first();
    }

    public function test_from_draft_to_paid_with_two_people(): void
    {
        $asha = $this->employee(1000000);
        $run = $this->start();
        $this->assertSame([100000, 900000, 103000, 797000], [$this->slip($asha)->nssf_employee, $this->slip($asha)->taxable, $this->slip($asha)->paye, $this->slip($asha)->net]);
        $this->get("/office/payroll/runs/{$run->id}")->assertOk()->assertInertia(fn ($p) => $p->where('run.net', 797000)->where('run.payslips_count', 1)->missing('payslips.0.details'));
        $url = "/office/payroll/runs/{$run->id}";

        $this->get("{$url}/export/payments")->assertStatus(422);
        $this->post("{$url}/pay", ['paid_on' => '2026-11-27'])->assertSessionHasErrors('run');
        $this->post("{$url}/submit")->assertSessionHasNoErrors();
        $this->post("{$url}/calculate")->assertSessionHasErrors('run');
        $this->post("{$url}/decide", ['approve' => true])->assertForbidden();
        $admin = $this->person('Admin');
        $run->refresh()->update(['prepared_by' => $admin->id]);
        $this->actingAs($admin)->post("{$url}/decide", ['approve' => true])->assertSessionHasErrors('decision');
        $this->actingAs($this->director)->post("{$url}/decide", ['approve' => false, 'comment' => 'Check'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', 'Check'], [$run->refresh()->status, $run->note]);
        $this->actingAs($this->finance)->post("{$url}/submit")->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post("{$url}/decide", ['approve' => true])->assertSessionHasNoErrors();

        // Nobody sees the payslip before the money is sent, and nobody sees somebody else's.
        $pdf = '/office/payslips/'.$this->slip($asha)->id.'/pdf';
        $this->actingAs($asha)->get($pdf)->assertForbidden();
        $this->get('/office/my-pay')->assertInertia(fn ($p) => $p->where('salary', 1000000)->has('payslips', 0));
        $csv = $this->actingAs($this->finance)->get("{$url}/export/payments")->assertOk()->streamedContent();
        $this->assertStringContainsString('0150123456789', $csv);
        $this->assertStringContainsString('797000', $csv);
        $bank = Account::create(['name' => 'Bank', 'kind' => 'bank', 'currency' => 'TZS', 'opening_balance' => 1000000, 'opened_on' => '2026-01-01']);
        $this->post("{$url}/pay", ['paid_on' => '2026-11-27'])->assertSessionHasErrors('account_id');
        $this->assertSame('approved', $run->refresh()->status);
        $this->post("{$url}/pay", ['paid_on' => '2026-11-27', 'payment_reference' => 'BATCH-1', 'account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->assertSame(['paid', 203000], [$run->refresh()->status, $bank->balance()]);
        $slip = $this->slip($asha);
        $costs = app(FinanceReport::class)->result(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), 'TZS')->groupBy('category')->map->sum('amount');
        $this->assertSame([1000000, $slip->nssf_employer + $slip->wcf + $run->sdl], [$costs['salaries'], $costs['employer_contributions']]);
        $this->assertSame('Your payslip for November 2026 is ready', $asha->notifications()->first()->data['title']);
        $this->actingAs($asha)->get($pdf)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/office/my-pay')->assertInertia(fn ($p) => $p->has('payslips', 1)->missing('payslips.0.details'));
        $this->actingAs($this->person())->get($pdf)->assertForbidden();

        $this->actingAs($this->director)->post("{$url}/reopen")->assertSessionHasErrors('run');
        $this->actingAs($this->finance)->delete($url)->assertStatus(422);
        foreach (['register', 'paye', 'nssf', 'wcf', 'heslb'] as $report) {
            $this->get("{$url}/export/{$report}")->assertOk();
        }
        $this->assertStringContainsString('797000', $this->get('/office/payroll/years/2026')->assertOk()->streamedContent());
        $this->get('/office/payroll/payslips/'.$this->slip($asha)->id)->assertOk();
    }

    public function test_grades_components_overtime_leave_and_one_off_amounts(): void
    {
        $this->actingAs($this->finance);
        $add = fn (array $c) => $this->post('/office/payroll/components', ['kind' => 'allowance', 'calculation' => 'fixed', 'taxable' => true, 'pensionable' => true, 'before_tax' => false, 'active' => true, ...$c])->assertSessionHasNoErrors();
        $add(['name' => 'Housing', 'calculation' => 'percent', 'value' => '20']);
        $add(['name' => 'Transport', 'value' => '50,000', 'taxable' => false, 'pensionable' => false]);
        $add(['name' => 'Union', 'kind' => 'deduction', 'value' => '10,000']);
        [$housing, $transport, $union] = [PayComponent::firstWhere('name', 'Housing'), PayComponent::firstWhere('name', 'Transport'), PayComponent::firstWhere('name', 'Union')];
        $this->post('/office/payroll/grades', ['name' => 'G1', 'min_salary' => '2,000,000', 'max_salary' => '1'])->assertSessionHasErrors('max_salary');
        $this->post('/office/payroll/grades', ['name' => 'G1', 'min_salary' => '500,000', 'max_salary' => '1,000,000'])->assertSessionHasNoErrors();
        $grade = PayGrade::sole();
        $this->post("/office/payroll/grades/{$grade->id}/components", ['pay_component_id' => $housing->id]);
        $this->post("/office/payroll/grades/{$grade->id}/components", ['pay_component_id' => $transport->id, 'value' => '60000']);
        $this->delete("/office/payroll/components/{$housing->id}")->assertSessionHasErrors('component');

        $user = $this->employee(975000, ['pay_grade_id' => $grade->id]);
        $this->actingAs($this->finance)->post("/office/payroll/employees/{$user->id}/salaries", ['basic_salary' => '1000001', 'month' => '2026-12', 'reason' => 'x'])->assertSessionHasErrors('basic_salary');
        $own = ['pay_component_id' => $union->id, 'starts_on' => '2026-11-01'];
        $this->post("/office/payroll/employees/{$user->id}/components", $own)->assertSessionHasNoErrors();
        $this->post("/office/payroll/employees/{$user->id}/components", $own)->assertSessionHasErrors('pay_component_id');
        $this->post("/office/payroll/employees/{$user->id}/components", [...$own, 'pay_component_id' => $transport->id, 'value' => '70000'])->assertSessionHasNoErrors();

        $this->actingAs($user)->post('/office/overtime', ['worked_on' => '2026-11-10', 'hours' => 2, 'kind' => 'normal', 'reason' => 'Release'])->assertSessionHasNoErrors();
        $overtime = Overtime::sole();
        $this->post("/office/overtime/{$overtime->id}/decide", ['approve' => true])->assertForbidden();
        $this->actingAs($this->director)->post("/office/overtime/{$overtime->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $type = LeaveType::firstWhere('name', 'Unpaid leave');
        // 30 Nov 2026 is a Monday: one of the three days falls in November, which has 21 working days.
        LeaveRequest::create(['user_id' => $user->id, 'leave_type_id' => $type->id, 'starts_on' => '2026-11-30', 'ends_on' => '2026-12-02', 'days' => 3, 'status' => 'approved']);

        // Sunday 8 to Tuesday 10 November at half pay: two working days, one day of salary.
        LeaveRequest::create(['user_id' => $user->id, 'leave_type_id' => LeaveType::firstWhere('pay_percent', 50)->id, 'starts_on' => '2026-11-08', 'ends_on' => '2026-11-10', 'days' => 3, 'status' => 'approved']);

        $run = $this->start();
        $this->post("/office/payroll/runs/{$run->id}/adjustments", ['user_ids' => [$user->id], 'kind' => 'earning', 'name' => 'Bonus', 'amount' => '100,000', 'taxable' => true, 'pensionable' => false])->assertSessionHasNoErrors();
        $slip = $this->slip($user);
        $lines = collect($slip->lines)->pluck('amount', 'name');
        $this->assertSame([195000, 70000, -46429, 15000, 100000, 10000], [$lines['Housing'], $lines['Transport'], $lines['Unpaid leave (1 days)'], $lines['Overtime, normal (2 h)'], $lines['Bonus'], $lines['Union']]);
        $this->assertSame(-46429, $lines['Leave at 50% pay (2 days)']);
        $this->assertSame(975000 + 195000 - 46429 * 2 + 15000, $slip->pensionable);
        $this->assertSame($slip->pensionable + 100000 - $slip->nssf_employee, $slip->taxable);
        $this->assertSame($slip->id, $overtime->refresh()->payslip_id);

        // Deleting the draft frees the overtime for the next one.
        $this->delete("/office/payroll/runs/{$run->id}")->assertSessionHasNoErrors();
        $this->assertNull($overtime->refresh()->payslip_id);
    }

    public function test_loan_is_approved_paid_out_and_taken_from_the_salary(): void
    {
        $user = $this->employee(1000000);
        $this->actingAs($user)->post('/office/loans', ['kind' => 'loan', 'amount' => '250,000', 'installment' => '200,000', 'month' => '2026-11', 'reason' => 'School fees'])->assertSessionHasNoErrors();
        $loan = Loan::sole();
        $this->post("/office/loans/{$loan->id}/pay-out", ['paid_out_on' => '2026-11-20'])->assertForbidden();
        $this->actingAs($this->director)->post("/office/loans/{$loan->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post("/office/loans/{$loan->id}/pay-out", ['paid_out_on' => '2026-11-20'])->assertSessionHasNoErrors();

        $run = $this->start();
        $this->assertSame(597000, $this->slip($user)->net);
        $this->post("/office/payroll/runs/{$run->id}/submit")->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post("/office/payroll/runs/{$run->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame(50000, $loan->load('repayments')->balance());
        $this->post("/office/payroll/runs/{$run->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame(250000, $loan->load('repayments')->balance());

        // Money brought back by hand changes the draft, so it has to be looked at again before it goes out.
        $this->actingAs($this->finance)->post("/office/loans/{$loan->id}/repayments", ['amount' => '250001', 'paid_on' => '2026-11-25'])->assertSessionHasErrors('amount');
        $this->post("/office/loans/{$loan->id}/repayments", ['amount' => '100,000', 'paid_on' => '2026-11-25'])->assertSessionHasNoErrors();
        $this->post("/office/payroll/runs/{$run->id}/submit")->assertSessionHasErrors('run');
        $this->post("/office/payroll/runs/{$run->id}/submit")->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post("/office/payroll/runs/{$run->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame('completed', $loan->refresh()->status);
    }

    public function test_salary_planning_needs_a_second_person(): void
    {
        [$a, $b] = [$this->employee(1000000), $this->employee(600000)];
        $this->actingAs($this->finance)->post('/office/payroll/salaries/review', ['percent' => 10, 'month' => '2026-12', 'reason' => 'Yearly review'])->assertSessionHasNoErrors();
        $this->assertSame([1100000, 660000], SalaryRevision::where('status', 'pending')->orderBy('id')->pluck('basic_salary')->sortDesc()->values()->all());
        $this->post('/office/payroll/salaries/decide', ['all' => true, 'approve' => true])->assertForbidden();
        $admin = $this->person('Admin');
        SalaryRevision::where('user_id', $b->id)->where('status', 'pending')->update(['proposed_by' => $admin->id]);
        $this->actingAs($admin)->post('/office/payroll/salaries/decide', ['all' => true, 'approve' => true])->assertSessionHasNoErrors();
        $this->assertSame([1000000, 1100000], [$a->salaries()->inForce('2026-11-01')->value('basic_salary'), $a->salaries()->inForce('2026-12-01')->value('basic_salary')]);
        $this->assertSame(600000, $b->salaries()->inForce('2026-12-01')->value('basic_salary'));
        $this->actingAs($this->finance)->put("/office/payroll/employees/{$this->finance->id}", $this->details())->assertSessionHasErrors('pay');
        $this->assertSame(0, PayProfile::where('user_id', $this->finance->id)->count());
    }

    public function test_part_months_missing_details_and_rates(): void
    {
        // Joined on Monday 16 November: 11 of 21 working days.
        $new = $this->employee(2100000, ['contract_starts_on' => '2026-11-16', 'account_number' => '']);
        $gone = $this->employee(1000000, ['contract_type' => 'fixed_term', 'contract_ends_on' => '2026-10-31']);
        $run = $this->start();
        $this->assertSame([1100000, 11, 21], [$this->slip($new)->basic, $this->slip($new)->days_paid, $this->slip($new)->days_in_month]);
        $this->assertFalse(Payslip::where('user_id', $gone->id)->exists());
        $messages = collect($run->refresh()->warnings);
        $this->assertStringContainsString('bank account', $messages->firstWhere('user_id', $new->id)['message']);
        $this->assertStringContainsString('contract has ended', $messages->firstWhere('user_id', $gone->id)['message']);
        $this->assertSame(0, $run->sdl);
        $this->assertStringNotContainsString('CRDB', DB::table('pay_profiles')->pluck('details')->join(' '));

        $rates = PayrollService::rates();
        $percent = fn (string $k) => $rates[$k] / 100;
        $form = [
            'paye_bands' => array_map(fn ($b) => ['over' => $b['over'], 'rate' => $b['rate'] / 100], $rates['paye_bands']),
            ...collect(['non_resident', 'secondary', 'nssf_employee', 'nssf_employer', 'wcf', 'sdl', 'heslb'])->mapWithKeys(fn ($k) => [$k => $percent($k)])->all(),
            'heslb_base' => 'gross', 'sdl_min_employees' => 1, 'overtime_normal' => 1.5, 'overtime_rest_day' => 2, 'overtime_night' => 1.575, 'hours_per_month' => 195,
        ];
        $this->put('/office/payroll/rates', [...$form, 'paye_bands' => [['over' => 5, 'rate' => 1]]])->assertSessionHasErrors('paye_bands');
        $this->put('/office/payroll/rates', $form)->assertSessionHasNoErrors();
        $this->assertSame([...$rates, 'heslb_base' => 'gross', 'sdl_min_employees' => 1], array_replace($rates, PayrollService::rates()));
        $this->post("/office/payroll/runs/{$run->id}/calculate")->assertSessionHasNoErrors();
        $this->assertSame(38500, $run->refresh()->sdl);
        $this->post('/office/payroll/runs', ['month' => '2026-12'])->assertSessionHasErrors('month');
    }

    public function test_salaries_stay_private(): void
    {
        $user = $this->employee(1000000);
        $run = $this->start();

        foreach (['Staff', 'Manager'] as $role) {
            $this->actingAs($this->person($role));
            foreach (['', '/employees', "/employees/{$user->id}", '/salaries', '/structure', '/rates', "/runs/{$run->id}", '/years/2026'] as $page) {
                $this->get("/office/payroll{$page}")->assertForbidden();
            }
            $this->get('/office/loans')->assertOk();
            $this->get('/office/overtime')->assertOk();
            $this->get('/office/my-pay')->assertOk();
        }

        foreach ([$this->director, $this->finance] as $person) {
            $this->actingAs($person);
            foreach (['', '/employees', "/employees/{$user->id}", '/salaries', '/structure', '/rates', "/runs/{$run->id}"] as $page) {
                $this->get("/office/payroll{$page}")->assertOk();
            }
        }
        $this->actingAs($this->director)->delete("/office/payroll/runs/{$run->id}")->assertForbidden();
    }
}
