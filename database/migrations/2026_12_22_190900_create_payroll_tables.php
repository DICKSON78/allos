<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** All amounts are whole shillings. Rates are basis points: 1000 is 10%. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', fn (Blueprint $t) => $t->boolean('paid')->default(true));

        Schema::create('pay_grades', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->text('description')->nullable();
            $t->unsignedBigInteger('min_salary');
            $t->unsignedBigInteger('max_salary');
            $t->timestamps();
        });
        Schema::create('pay_components', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('kind', 20); // allowance, deduction
            $t->string('calculation', 20); // fixed, percent (of basic salary)
            $t->unsignedBigInteger('value')->default(0);
            $t->boolean('taxable')->default(true);
            $t->boolean('pensionable')->default(true);
            $t->boolean('before_tax')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('pay_component_pay_grade', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pay_grade_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pay_component_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('value')->nullable();
            $t->unique(['pay_grade_id', 'pay_component_id']);
        });
        Schema::create('pay_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('pay_grade_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('contract_type', 20);
            $t->date('contract_starts_on');
            $t->date('contract_ends_on')->nullable();
            $t->string('tax_status', 20)->default('resident');
            $t->boolean('nssf')->default(true);
            $t->boolean('heslb')->default(false);
            $t->string('payment_method', 20)->default('bank');
            $t->text('details')->nullable(); // encrypted: account and government numbers
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('salary_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('basic_salary');
            $t->date('effective_on'); // always the first day of a month
            $t->string('reason');
            $t->string('status', 20)->default('pending')->index();
            $t->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->dateTime('decided_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'effective_on']);
        });
        Schema::create('employee_components', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('pay_component_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('value')->nullable();
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->timestamps();
        });
        Schema::create('payroll_runs', function (Blueprint $t) {
            $t->id();
            $t->date('month')->unique();
            $t->string('status', 20)->default('draft')->index();
            $t->json('rates')->nullable();
            $t->json('warnings')->nullable();
            $t->unsignedBigInteger('sdl')->default(0);
            $t->foreignId('prepared_by')->constrained('users')->restrictOnDelete();
            $t->dateTime('calculated_at')->nullable();
            $t->dateTime('submitted_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->dateTime('approved_at')->nullable();
            $t->date('paid_on')->nullable();
            $t->string('payment_reference')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });
        Schema::create('payslips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('name');
            $t->string('job_title')->nullable();
            $t->string('department')->nullable();
            $t->string('tax_status', 20);
            $t->unsignedSmallInteger('days_paid');
            $t->unsignedSmallInteger('days_in_month');
            foreach (['basic', 'gross', 'taxable', 'pensionable', 'paye', 'nssf_employee', 'nssf_employer', 'wcf', 'heslb', 'other_deductions'] as $column) {
                $t->unsignedBigInteger($column);
            }
            $t->bigInteger('net');
            $t->json('lines');
            $t->string('payment_method', 20);
            $t->text('details')->nullable(); // encrypted
            $t->timestamps();
            $t->unique(['payroll_run_id', 'user_id']);
        });
        Schema::create('payroll_adjustments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->date('month')->index();
            $t->string('kind', 20); // earning, deduction
            $t->string('name');
            $t->unsignedBigInteger('amount');
            $t->boolean('taxable')->default(true);
            $t->boolean('pensionable')->default(true);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('loans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('kind', 20); // loan, advance
            $t->unsignedBigInteger('amount');
            $t->unsignedBigInteger('installment');
            $t->date('starts_on');
            $t->string('reason');
            $t->string('status', 20)->default('pending')->index();
            $t->date('paid_out_on')->nullable();
            $t->timestamps();
        });
        Schema::create('loan_repayments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('loan_id')->constrained()->restrictOnDelete();
            $t->foreignId('payslip_id')->nullable()->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('amount');
            $t->date('paid_on');
            $t->string('note')->nullable();
            $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('overtimes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->date('worked_on')->index();
            $t->unsignedSmallInteger('minutes');
            $t->string('kind', 20)->default('normal');
            $t->string('reason');
            $t->string('status', 20)->default('pending')->index();
            $t->foreignId('payslip_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['overtimes', 'loan_repayments', 'loans', 'payroll_adjustments', 'payslips', 'payroll_runs', 'employee_components', 'salary_revisions', 'pay_profiles', 'pay_component_pay_grade', 'pay_components', 'pay_grades'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('leave_types', fn (Blueprint $t) => $t->dropColumn('paid'));
    }
};
