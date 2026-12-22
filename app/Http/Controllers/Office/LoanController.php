<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\LedgerService;
use App\Services\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Staff loans and salary advances, without interest. */
class LoanController extends Controller
{
    public function __construct(private ApprovalService $approvals, private LedgerService $ledger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = $user->can('payroll.view');

        return Inertia::render('office/loans', [
            'loans' => Loan::with('user:id,name', 'repayments', 'approvals.decider:id,name')->when(! $all, fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(30)
                ->through(fn (Loan $l) => [...$l->toArray(), 'balance' => $l->balance()]),
            'users' => $user->can('payroll.manage') ? User::options() : [],
            'accounts' => $user->can('payroll.manage') ? Account::choices() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $loan = Loan::create([...$data, 'user_id' => $data['user_id'] ?? $request->user()->id, 'status' => 'pending']);
        $this->approvals->submitted($loan->load('user'));

        return $this->done('Request sent.');
    }

    public function update(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless($loan->user_id === $request->user()->id || $request->user()->can('payroll.manage'), 403);
        abort_unless($loan->status === 'pending', 422, 'Only waiting requests can be changed.');
        $data = $this->validated($request);
        unset($data['user_id']);
        $loan->update($data);

        return $this->done('Request updated.');
    }

    public function decide(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->approvals->decide($loan->load('user'), $request->user(), (bool) $data['approve'], $data['comment'] ?? null);

        return $this->done('Decision saved.');
    }

    public function cancel(Request $request, Loan $loan): RedirectResponse
    {
        $this->approvals->cancel($loan, $request->user());

        return $this->done('Request cancelled.');
    }

    public function payOut(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate(['paid_out_on' => ['required', 'date', 'before_or_equal:today'], ...LedgerService::rules()]);
        DB::transaction(function () use ($loan, $data) {
            $updated = Loan::whereKey($loan->id)->where('status', 'approved')->update(['paid_out_on' => $data['paid_out_on'], 'status' => 'active']);
            abort_unless($updated, 422, 'Only approved loans can be paid out.');
            $this->ledger->pay($loan, -$loan->amount, 'TZS', $data, 'paid_out_on', 'staff_loan', "{$loan->approvalLabel()} to {$loan->load('user')->user->name}");
        });

        return $this->done('Paid out. Repayments start with the payroll.');
    }

    /** Money the employee brings back outside the payroll. */
    public function repay(Request $request, Loan $loan, PayrollService $payroll): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required'], 'paid_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255'], ...LedgerService::rules()]);
        $data['amount'] = $this->money($data['amount'], 'TZS', 'amount');

        DB::transaction(function () use ($loan, $data, $request, $payroll) {
            $locked = Loan::with('repayments')->lockForUpdate()->findOrFail($loan->id);

            if ($locked->status !== 'active' || $data['amount'] > $locked->balance()) {
                throw ValidationException::withMessages(['amount' => 'The amount is more than what is still owed.']);
            }

            $repayment = $locked->repayments()->create([...Arr::except($data, ['account_id', 'account_amount']), 'recorded_by' => $request->user()->id]);
            $this->ledger->pay($repayment, $data['amount'], 'TZS', $data, 'paid_on', 'staff_loan', "Repayment from {$locked->load('user')->user->name}");
            $payroll->settle($locked);
        });

        return $this->done('Repayment recorded.');
    }

    public function destroyRepayment(Loan $loan, LoanRepayment $repayment, PayrollService $payroll): RedirectResponse
    {
        abort_unless($repayment->loan_id === $loan->id, 404);
        abort_if($repayment->payslip_id, 422, 'This repayment belongs to a payroll.');
        DB::transaction(function () use ($repayment, $loan, $payroll) {
            $this->ledger->undo($repayment, $repayment->paid_on);
            $repayment->delete();
            $payroll->settle($loan);
        });

        return $this->done('Repayment removed.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'user_id' => [$request->user()->can('payroll.manage') ? 'nullable' : 'prohibited', $this->activeUser()],
            'kind' => ['required', Rule::in(['advance', 'loan'])], 'amount' => ['required'], 'installment' => ['required'],
            'month' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'max:255'],
        ]);
        $data['amount'] = $this->money($data['amount'], 'TZS', 'amount');
        $data['installment'] = $this->money($data['installment'], 'TZS', 'installment');

        if ($data['installment'] > $data['amount']) {
            throw ValidationException::withMessages(['installment' => 'The monthly repayment is more than the amount.']);
        }

        $data['starts_on'] = "{$data['month']}-01";
        unset($data['month']);

        return $data;
    }
}
