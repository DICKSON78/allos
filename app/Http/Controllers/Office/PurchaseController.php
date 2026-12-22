<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = $user->can('spending.approve') || $user->can('finance.manage');

        return Inertia::render('office/purchases', [
            'purchases' => PurchaseRequest::with('user:id,name', 'supplier:id,name', 'items', 'approvals.decider:id,name')
                ->when(! $all, fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(30),
            'suppliers' => Supplier::orderBy('name')->when(! $all, fn ($q) => $q->select('id', 'name'))->get(),
            'currencies' => config('office.currencies'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'justification' => ['nullable', 'string', 'max:3000'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'currency' => ['required', Rule::in(config('office.currencies'))],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => ['required'],
        ]);
        $items = collect($data['items'])->map(fn ($i, $n) => [
            'description' => $i['description'], 'quantity' => (int) $i['quantity'],
            'unit_price' => $this->money($i['unit_price'], $data['currency'], "items.{$n}.unit_price"),
        ]);

        $purchase = DB::transaction(function () use ($data, $items, $request) {
            $purchase = PurchaseRequest::create([
                ...collect($data)->except('items'), 'user_id' => $request->user()->id, 'status' => 'pending',
                'total' => $items->sum(fn ($i) => $i['quantity'] * $i['unit_price']),
            ]);
            $purchase->items()->createMany($items);

            return $purchase;
        });
        $this->approvals->submitted($purchase->load('user'));

        return $this->done('Purchase request submitted.');
    }

    public function decide(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->approvals->decide($purchase->load('user'), $request->user(), (bool) $data['approve'], $data['comment'] ?? null);

        return $this->done('Decision saved.');
    }

    public function cancel(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $this->approvals->cancel($purchase, $request->user());

        return $this->done('Request cancelled.');
    }

    /** approved -> ordered -> received */
    public function advance(PurchaseRequest $purchase): RedirectResponse
    {
        $next = ['approved' => 'ordered', 'ordered' => 'received'][$purchase->status] ?? null;
        abort_unless($next, 422, 'This request cannot move forward.');
        $purchase->update(['status' => $next]);

        return $this->done('Purchase updated.');
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        Supplier::create($this->supplier($request));

        return $this->done('Supplier added.');
    }

    public function updateSupplier(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->supplier($request));

        return $this->done('Supplier updated.');
    }

    private function supplier(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:60'],
        ]);
    }
}
