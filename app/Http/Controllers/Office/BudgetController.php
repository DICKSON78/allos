<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Budget;
use App\Models\Department;
use App\Models\Expense;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What each department may spend in a year against approved expenses, purchases and bills in shillings. */
class BudgetController extends Controller
{
    public function index(Request $request): Response
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2020,2100']])['year'] ?? now()->year);
        $spent = fn ($query, string $table, string $amount, string $date) => $query->join('users', 'users.id', '=', "{$table}.user_id")->where("{$table}.currency", 'TZS')->whereYear("{$table}.{$date}", $year)
            ->selectRaw("coalesce(users.department_id, 0) as department, sum({$amount}) as total")->groupBy('department')->pluck('total', 'department');
        $expenses = $spent(Expense::whereIn('expenses.status', ['approved', 'paid']), 'expenses', 'amount', 'spent_on');
        $purchases = $spent(PurchaseRequest::whereIn('purchase_requests.status', PurchaseRequest::BOUND), 'purchase_requests', 'committed', 'created_at');
        // An order takes the place of the part of the request that it covers.
        $orders = PurchaseOrder::whereIn('status', PurchaseOrder::BOUND)->where('currency', 'TZS')->whereYear('created_at', $year)->selectRaw('coalesce(department_id, 0) as department, sum(committed) as total')->groupBy('department')->pluck('total', 'department');
        // Bills for a purchase are in the purchases already.
        $bills = Bill::where('status', 'approved')->whereNull('purchase_request_id')->whereNull('purchase_order_id')->where('currency', 'TZS')->whereYear('issued_on', $year)->selectRaw('coalesce(department_id, 0) as department, sum(total) as total')->groupBy('department')->pluck('total', 'department');
        $budgets = Budget::where('year', $year)->get()->keyBy('department_id');
        $row = fn (int $id, string $name) => ['id' => $id, 'name' => $name, 'budget_id' => $budgets[$id]->id ?? null, 'budget' => $budgets[$id]->amount ?? 0, 'expenses' => (int) ($expenses[$id] ?? 0), 'purchases' => (int) ($purchases[$id] ?? 0) + (int) ($orders[$id] ?? 0), 'bills' => (int) ($bills[$id] ?? 0)];
        $rows = Department::orderBy('name')->get(['id', 'name'])->map(fn ($d) => $row($d->id, $d->name));

        // People without a department still spend money.
        return Inertia::render('office/budgets', ['year' => $year, 'rows' => isset($expenses[0]) || isset($purchases[0]) || isset($orders[0]) || isset($bills[0]) ? $rows->push($row(0, 'No department')) : $rows]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['department_id' => ['required', 'exists:departments,id'], 'year' => ['required', 'integer', 'between:2020,2100'], 'amount' => ['required']]);
        Budget::updateOrCreate(['year' => $data['year'], 'department_id' => $data['department_id']], ['amount' => $this->money($data['amount'], 'TZS', 'amount')]);

        return $this->done('Budget saved.');
    }

    public function destroy(Budget $budget): RedirectResponse
    {
        $budget->delete();

        return $this->done('Budget removed.');
    }
}
