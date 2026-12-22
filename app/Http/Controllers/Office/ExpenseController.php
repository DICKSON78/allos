<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Expense;
use App\Models\Project;
use App\Services\ApprovalService;
use App\Services\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function __construct(private ApprovalService $approvals, private LedgerService $ledger) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = $user->can('spending.approve') || $user->can('finance.manage');

        $status = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'paid', 'cancelled'])]])['status'] ?? null;

        return Inertia::render('office/expenses', [
            'expenses' => Expense::with('user:id,name', 'project:id,name', 'attachments', 'approvals.decider:id,name')
                ->when(! $all, fn ($q) => $q->where('user_id', $user->id))
                ->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'categories' => Expense::CATEGORIES,
            'projects' => Project::visibleTo($user)->where('is_template', false)->orderBy('name')->get(['id', 'name']),
            'currencies' => config('office.currencies'),
            'accounts' => $user->can('finance.manage') ? Account::choices() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $expense = Expense::create([...$data, 'user_id' => $request->user()->id, 'status' => 'pending']);

        if ($request->hasFile('receipt')) {
            $expense->attach($request->file('receipt'), $request->user()->id);
        }

        $this->approvals->submitted($expense->load('user'));

        return $this->done('Expense submitted.');
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($expense->user_id === $request->user()->id, 403);
        $data = $this->validated($request);
        abort_unless(Expense::whereKey($expense->id)->where('status', 'pending')->update([...$data, 'updated_at' => now()]), 422, 'This expense has already been decided.');

        if ($request->hasFile('receipt')) {
            $expense->attach($request->file('receipt'), $request->user()->id);
        }

        return $this->done('Expense changed.');
    }

    /** Only claims that never became money can go. */
    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($expense->user_id === $request->user()->id && in_array($expense->status, ['pending', 'rejected', 'cancelled'], true), 403);
        DB::transaction(function () use ($expense) {
            AttachmentController::purge($expense);
            $expense->approvals()->delete();
            $expense->delete();
        });

        return $this->done('Expense deleted.');
    }

    public function decide(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->approvals->decide($expense->load('user'), $request->user(), (bool) $data['approve'], $data['comment'] ?? null);

        return $this->done('Decision saved.');
    }

    public function cancel(Request $request, Expense $expense): RedirectResponse
    {
        $this->approvals->cancel($expense, $request->user());

        return $this->done('Expense cancelled.');
    }

    public function pay(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['payment_reference' => ['nullable', 'string', 'max:255'], 'paid_on' => ['nullable', 'date', 'before_or_equal:today'], ...LedgerService::rules()]);
        $data['paid_on'] ??= today()->toDateString();
        DB::transaction(function () use ($expense, $data) {
            $updated = Expense::whereKey($expense->id)->where('status', 'approved')->update(['status' => 'paid', 'paid_at' => $data['paid_on'], 'payment_reference' => $data['payment_reference'] ?? null]);
            abort_unless($updated, 422, 'Only approved expenses can be paid.');
            $this->ledger->pay($expense, -$expense->amount, $expense->currency, $data, 'paid_on', 'expense_claim', "{$expense->load('user')->user->name}: {$expense->description}", $data['payment_reference'] ?? null);
        });

        return $this->done('Marked as paid.');
    }

    /** For a claim that was marked as paid by mistake. */
    public function unpay(Expense $expense): RedirectResponse
    {
        abort_unless($expense->status === 'paid', 422);
        DB::transaction(function () use ($expense) {
            $this->ledger->undo($expense, $expense->paid_at);
            $expense->update(['status' => 'approved', 'paid_at' => null, 'payment_reference' => null]);
        });

        return $this->done('The claim waits for payment again.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(Expense::CATEGORIES)],
            'currency' => ['required', Rule::in(config('office.currencies'))],
            'amount' => ['required'],
            'spent_on' => ['required', 'date', 'before_or_equal:today'],
            'project_id' => ['nullable', 'integer'],
            'receipt' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')],
        ]);
        $data['amount'] = $this->money($data['amount'], $data['currency'], 'amount');
        unset($data['receipt']);

        if (! empty($data['project_id'])) {
            $this->authorize('view', Project::findOrFail($data['project_id']));
        }

        return $data;
    }
}
