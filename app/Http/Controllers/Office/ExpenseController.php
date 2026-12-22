<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Project;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = $user->can('spending.approve') || $user->can('finance.manage');

        return Inertia::render('office/expenses', [
            'expenses' => Expense::with('user:id,name', 'project:id,name', 'attachments', 'approvals.decider:id,name')
                ->when(! $all, fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(30),
            'categories' => Expense::CATEGORIES,
            'projects' => Project::visibleTo($user)->where('is_template', false)->orderBy('name')->get(['id', 'name']),
            'currencies' => config('office.currencies'),
        ]);
    }

    public function store(Request $request): RedirectResponse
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

        $expense = Expense::create([...$data, 'user_id' => $request->user()->id, 'status' => 'pending']);

        if ($request->hasFile('receipt')) {
            $expense->attach($request->file('receipt'), $request->user()->id);
        }

        $this->approvals->submitted($expense->load('user'));

        return $this->done('Expense submitted.');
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

    public function pay(Expense $expense): RedirectResponse
    {
        $updated = Expense::whereKey($expense->id)->where('status', 'approved')->update(['status' => 'paid', 'paid_at' => now()]);
        abort_unless($updated, 422, 'Only approved expenses can be paid.');

        return $this->done('Marked as paid.');
    }
}
