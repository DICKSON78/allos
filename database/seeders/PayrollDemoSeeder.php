<?php

namespace Database\Seeders;

use App\Models\Loan;
use App\Models\Overtime;
use App\Models\PayComponent;
use App\Models\PayGrade;
use App\Models\PayProfile;
use App\Models\PayrollRun;
use App\Models\SalaryRevision;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Database\Seeder;

/** Invented salaries for the sample accounts. office:go-live removes them. */
class PayrollDemoSeeder extends Seeder
{
    public function run(PayrollService $payroll): void
    {
        if (PayProfile::exists() || User::where('email', 'not like', '%@allos.test')->exists()) {
            return;
        }

        $users = User::whereIn('email', ['admin@allos.test', 'manager@allos.test', 'hr@allos.test', 'finance@allos.test', 'staff@allos.test'])->get()->keyBy(fn ($u) => strtok($u->email, '@'));
        $housing = PayComponent::create(['name' => 'Housing allowance', 'kind' => 'allowance', 'calculation' => 'percent', 'value' => 1500]);
        $transport = PayComponent::create(['name' => 'Transport allowance', 'kind' => 'allowance', 'calculation' => 'fixed', 'value' => 100000]);
        $grades = collect([['G1 Officer', 600000, 1500000], ['G2 Senior', 1500000, 3000000], ['G3 Management', 3000000, 8000000]])->map(function ($g) use ($housing, $transport) {
            $grade = PayGrade::create(['name' => $g[0], 'min_salary' => $g[1], 'max_salary' => $g[2]]);
            $grade->components()->attach([$housing->id, $transport->id]);

            return $grade;
        });

        foreach (['admin' => [2, 4500000], 'manager' => [2, 3200000], 'hr' => [0, 1400000], 'finance' => [1, 1800000], 'staff' => [0, 1200000]] as $key => [$grade, $salary]) {
            PayProfile::create(['user_id' => $users[$key]->id, 'pay_grade_id' => $grades[$grade]->id, 'contract_type' => 'permanent', 'contract_starts_on' => '2026-01-05', 'payment_method' => 'bank',
                'details' => ['bank_name' => 'Sample Bank', 'account_name' => $users[$key]->name, 'account_number' => '0000'.str_pad((string) $users[$key]->id, 8, '0', STR_PAD_LEFT)]]);
            SalaryRevision::create(['user_id' => $users[$key]->id, 'basic_salary' => $salary, 'effective_on' => '2026-01-01', 'reason' => 'Contract', 'status' => 'approved', 'proposed_by' => $users['hr']->id, 'decided_by' => $users['admin']->id, 'decided_at' => now()]);
        }

        $month = today()->startOfMonth();

        foreach ([2, 1] as $ago) {
            $run = PayrollRun::create(['month' => $month->subMonths($ago), 'status' => 'draft', 'prepared_by' => $users['finance']->id]);
            $payroll->calculate($run);
            $run->update(['status' => 'paid', 'approved_by' => $users['admin']->id, 'approved_at' => $run->month->addDays(24), 'paid_on' => $run->month->addDays(26), 'payment_reference' => 'SAMPLE']);
        }

        Loan::create(['user_id' => $users['staff']->id, 'kind' => 'advance', 'amount' => 300000, 'installment' => 100000, 'starts_on' => $month, 'reason' => 'School fees (sample)', 'status' => 'active', 'paid_out_on' => $month]);
        Overtime::create(['user_id' => $users['staff']->id, 'worked_on' => $month, 'minutes' => 180, 'kind' => 'normal', 'reason' => 'Release (sample)', 'status' => 'approved']);
        SalaryRevision::create(['user_id' => $users['staff']->id, 'basic_salary' => 1350000, 'effective_on' => $month->addMonth(), 'reason' => 'Yearly review', 'status' => 'pending', 'proposed_by' => $users['hr']->id]);
        $payroll->calculate(PayrollRun::create(['month' => $month, 'status' => 'draft', 'prepared_by' => $users['finance']->id]));
    }
}
