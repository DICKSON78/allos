<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Concerns\PricesLines;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Bill;
use App\Models\Department;
use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Services\ApprovalService;
use App\Services\LedgerService;
use App\Support\Repeats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Invoices from suppliers: entered by finance, approved by somebody else, then paid. */
class BillController extends Controller
{
    use PricesLines;

    private const FILTERS = ['pending', 'to_pay', 'overdue', 'paid', 'rejected', 'cancelled'];

    public function __construct(private ApprovalService $approvals, private LedgerService $ledger) {}

    public function index(Request $request): Response
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(self::FILTERS)]])['status'] ?? null;
        $paid = '(select coalesce(sum(amount), 0) from bill_payments where bill_id = bills.id)';
        $bills = Bill::with('supplier:id,name', 'project:id,name')->latest('issued_on')->latest('id');

        match ($status) {
            null => null,
            'to_pay' => $bills->where('status', 'approved')->whereRaw("total > {$paid}"),
            'overdue' => $bills->where('status', 'approved')->whereDate('due_on', '<', today())->whereRaw("total > {$paid}"),
            'paid' => $bills->where('status', 'approved')->whereRaw("total <= {$paid}"),
            default => $bills->where('status', $status),
        };

        return Inertia::render('office/finance/bills', ['bills' => $bills->paginate(30)->withQueryString()->through($this->summary(...)), 'status' => $status, 'filters' => self::FILTERS]);
    }

    public function create(Request $request): Response
    {
        $data = $request->validate(['purchase' => ['nullable', 'integer'], 'copy' => ['nullable', 'integer'], 'supplier' => ['nullable', 'integer']]);
        $from = null;

        if (! empty($data['purchase'])) {
            $purchase = PurchaseRequest::with('items', 'user:id,department_id')->whereIn('status', ['approved', 'ordered', 'received'])->findOrFail($data['purchase']);
            $from = [...$purchase->only('supplier_id', 'project_id', 'currency', 'items'), 'purchase_request_id' => $purchase->id, 'department_id' => $purchase->user->department_id];
        } elseif (! empty($data['copy'])) {
            $from = Bill::with('items')->findOrFail($data['copy'])->only('supplier_id', 'project_id', 'department_id', 'category', 'currency', 'discount_basis_points', 'tax_basis_points', 'notes', 'items');
        } elseif (! empty($data['supplier'])) {
            $from = ['supplier_id' => $data['supplier']];
        }

        return $this->form(null, $from);
    }

    public function edit(Bill $bill): Response
    {
        $this->onlyOpen($bill);

        return $this->form($bill->load('items'), null);
    }

    public function show(Bill $bill): Response
    {
        $bill->load('supplier', 'project:id,name', 'department:id,name', 'purchase:id,title,total,currency,status', 'user:id,name', 'items', 'attachments.user:id,name', 'approvals.decider:id,name', 'activities.user:id,name', 'payments.recorder:id,name', 'payments.entry.account:id,name');

        return Inertia::render('office/finance/bill', ['bill' => [...$bill->toArray(), ...$this->summary($bill)], 'accounts' => Account::choices(), 'repeats' => array_keys(Repeats::MONTHS)]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $items] = $this->validated($request);
        $bill = DB::transaction(function () use ($data, $items, $request) {
            $bill = Bill::create([...$data, 'number' => Bill::nextNumber(), 'user_id' => $request->user()->id, 'status' => 'pending']);
            $bill->items()->createMany($items);
            $bill->record('entered the bill');
            $this->approveMatched($bill);

            return $bill;
        }, 3);

        if ($request->hasFile('file')) {
            $bill->attach($request->file('file'), $request->user()->id);
        }

        if ($bill->status === 'pending') {
            $this->approvals->submitted($bill->load('user'));
        }

        return $this->done($bill->status === 'pending' ? 'Bill saved. It waits for approval.' : 'Bill saved. It matches the approved purchase, so it can be paid.', "/office/bills/{$bill->id}");
    }

    public function update(Request $request, Bill $bill): RedirectResponse
    {
        [$data, $items] = $this->validated($request, $bill);
        $this->ledger->assertOpen($bill->issued_on, 'issued_on');
        DB::transaction(function () use ($bill, $data, $items) {
            $bill->setRawAttributes(Bill::lockForUpdate()->find($bill->id)->getAttributes(), true);
            $this->onlyOpen($bill);
            $bill->update([...$data, 'status' => 'pending']);
            $bill->items()->delete();
            $bill->items()->createMany($items);
            $bill->record('changed the bill');
            $this->approveMatched($bill);
        });

        if ($request->hasFile('file')) {
            $bill->attach($request->file('file'), $request->user()->id);
        }

        if ($bill->status === 'pending') {
            $this->approvals->submitted($bill->load('user'));
        }

        return $this->done('Bill updated.', "/office/bills/{$bill->id}");
    }

    public function decide(Request $request, Bill $bill): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->approvals->decide($bill->load('user'), $request->user(), (bool) $data['approve'], $data['comment'] ?? null);
        $bill->record($data['approve'] ? 'approved the bill' : 'rejected the bill');

        return $this->done('Decision saved.');
    }

    public function cancel(Bill $bill): RedirectResponse
    {
        $this->ledger->assertOpen($bill->issued_on, 'bill');
        DB::transaction(function () use ($bill) {
            $locked = Bill::lockForUpdate()->find($bill->id);
            abort_if($locked->status === 'cancelled' || $locked->payments->isNotEmpty(), 422, 'Remove the payments first.');
            $bill->update(['status' => 'cancelled', 'repeats' => null, 'next_on' => null]);
            $bill->record('cancelled the bill');
        });

        return $this->done('Bill cancelled.');
    }

    /** Only bills that never counted can go. */
    public function destroy(Bill $bill): RedirectResponse
    {
        abort_unless(in_array($bill->status, ['pending', 'rejected'], true), 422, 'An approved bill can only be cancelled.');
        DB::transaction(function () use ($bill) {
            AttachmentController::purge($bill);
            $bill->approvals()->delete();
            $bill->activities()->delete();
            $bill->delete();
        });

        return $this->done('Bill deleted.', '/office/bills');
    }

    public function pay(Request $request, Bill $bill): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required'], 'withheld' => ['nullable'], 'paid_on' => ['required', 'date', 'before_or_equal:today'], 'method' => ['required', Rule::in(InvoiceController::METHODS)],
            'reference' => ['nullable', 'string', 'max:255'], ...LedgerService::rules(),
        ]);
        $data['amount'] = $this->money($data['amount'], $bill->currency, 'amount');
        $data['withheld'] = $this->money($data['withheld'] ?? 0, $bill->currency, 'withheld', allowZero: true);

        if ($data['withheld'] > $data['amount']) {
            throw ValidationException::withMessages(['withheld' => 'The tax held back is a part of the amount.']);
        }

        DB::transaction(function () use ($bill, $data, $request) {
            $locked = Bill::with('supplier:id,name')->lockForUpdate()->findOrFail($bill->id);

            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['amount' => 'Only approved bills can be paid.']);
            }

            if ($data['amount'] > $locked->balance()) {
                throw ValidationException::withMessages(['amount' => 'The payment is more than what is still owed.']);
            }

            $payment = $locked->payments()->create([...Arr::except($data, ['account_id', 'account_amount']), 'recorded_by' => $request->user()->id]);
            $this->ledger->pay($payment, $data['withheld'] - $data['amount'], $locked->currency, $data, 'paid_on', 'bill_payment', "{$locked->supplier->name}, {$locked->number}", $data['reference'] ?? null);
            $locked->record('recorded a payment');
        });

        return $this->done('Payment recorded.');
    }

    public function destroyPayment(Bill $bill, int $payment): RedirectResponse
    {
        $payment = $bill->payments()->findOrFail($payment);
        DB::transaction(function () use ($bill, $payment) {
            $this->ledger->undo($payment, $payment->paid_on);
            $payment->delete();
            $bill->record('removed a payment');
        });

        return $this->done('Payment removed.');
    }

    /** Makes the bill come back by itself, or stops that. */
    public function repeat(Request $request, Bill $bill): RedirectResponse
    {
        $repeats = $request->validate(['repeats' => ['nullable', Rule::in(array_keys(Repeats::MONTHS))]])['repeats'] ?? null;
        abort_if($repeats && ! in_array($bill->status, ['pending', 'approved'], true), 422, 'This bill cannot repeat.');
        $bill->update($this->repetition($repeats, $bill->issued_on));
        $bill->record($repeats ? "made the bill repeat {$repeats}" : 'stopped repeating the bill');

        return $this->done('Saved.');
    }

    public function attach(Request $request, Bill $bill): RedirectResponse
    {
        $bill->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(Bill $bill, int $file): RedirectResponse
    {
        AttachmentController::remove($bill->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    private function onlyOpen(Bill $bill): void
    {
        abort_unless(in_array($bill->status, ['pending', 'rejected'], true), 403, 'An approved bill cannot be changed. Cancel it and enter it again.');
    }

    /** A bill within an approved purchase was approved already. Tax may come on top, because requests have none. */
    private function approveMatched(Bill $bill): void
    {
        $purchase = $bill->purchase_request_id ? PurchaseRequest::lockForUpdate()->find($bill->purchase_request_id) : null;

        if (! $purchase || $purchase->currency !== $bill->currency || ! in_array($purchase->status, ['approved', 'ordered', 'received'], true)) {
            return;
        }

        $billed = (int) $purchase->bills()->whereKeyNot($bill->id)->where('status', 'approved')->selectRaw('sum(subtotal - discount) as net')->value('net');

        if ($billed + $bill->subtotal - $bill->discount <= $purchase->total) {
            $bill->update(['status' => 'approved']);
            $bill->record('matched the bill with an approved purchase');
        }
    }

    private function repetition(?string $repeats, $issued): array
    {
        return $repeats ? ['repeats' => $repeats, 'repeat_day' => $issued->day, 'next_on' => Repeats::after($issued, $repeats, $issued->day)] : ['repeats' => null, 'repeat_day' => null, 'next_on' => null];
    }

    private function form(?Bill $bill, ?array $from): Response
    {
        return Inertia::render('office/finance/bill-form', [
            'bill' => $bill, 'from' => $from, 'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'projects' => Project::where('is_template', false)->orderBy('name')->get(['id', 'name']), 'departments' => Department::orderBy('name')->get(['id', 'name']),
            'categories' => Bill::CATEGORIES, 'currencies' => config('office.currencies'), 'repeats' => array_keys(Repeats::MONTHS),
        ]);
    }

    private function summary(Bill $bill): array
    {
        return [
            ...$bill->only('id', 'number', 'supplier', 'project', 'supplier_reference', 'category', 'currency', 'total', 'repeats'), 'issued_on' => $bill->issued_on->toDateString(), 'due_on' => $bill->due_on->toDateString(),
            'next_on' => $bill->next_on?->toDateString(), 'paid' => $bill->paid(), 'balance' => $bill->balance(), 'display_status' => $bill->displayStatus(),
        ];
    }

    private function validated(Request $request, ?Bill $bill = null): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'], 'purchase_request_id' => ['nullable', 'exists:purchase_requests,id'], 'project_id' => ['nullable', 'exists:projects,id'], 'department_id' => ['nullable', 'exists:departments,id'],
            'supplier_reference' => ['nullable', 'string', 'max:255'], 'category' => ['required', Rule::in(Bill::CATEGORIES)], 'issued_on' => ['required', 'date', 'before_or_equal:today'], 'due_on' => ['required', 'date', 'after_or_equal:issued_on'],
            'repeats' => ['nullable', Rule::in(array_keys(Repeats::MONTHS))], 'notes' => ['nullable', 'string', 'max:3000'], 'file' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')], ...$this->lineRules(),
        ]);
        $this->ledger->assertOpen($data['issued_on'], 'issued_on');
        $reference = $data['supplier_reference'] ?? null;
        $twice = $reference ? Bill::where('supplier_id', $data['supplier_id'])->where('supplier_reference', $reference)->whereNotIn('status', ['cancelled', 'rejected'])->when($bill, fn ($q) => $q->whereKeyNot($bill->id))->first() : null;

        if ($twice) {
            throw ValidationException::withMessages(['supplier_reference' => "This invoice was entered already as {$twice->number}."]);
        }

        unset($data['file']);
        $data = [...$data, ...$this->repetition($data['repeats'] ?? null, today()->parse($data['issued_on']))];

        return $this->priced($data);
    }
}
