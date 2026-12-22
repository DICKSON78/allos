<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
            'purchases' => PurchaseRequest::with('user:id,name', 'supplier:id,name', 'project:id,name', 'attachments', 'items', 'approvals.decider:id,name')
                ->when(! $all, fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(30),
            'suppliers' => Supplier::orderBy('name')->when(! $all, fn ($q) => $q->select('id', 'name'))->get(),
            'projects' => Project::visibleTo($user)->where('is_template', false)->orderBy('name')->get(['id', 'name']),
            'currencies' => config('office.currencies'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $items] = $this->validated($request);

        $purchase = DB::transaction(function () use ($data, $items, $request) {
            $purchase = PurchaseRequest::create([
                ...$data, 'user_id' => $request->user()->id, 'status' => 'pending',
            ]);
            $purchase->items()->createMany($items);

            return $purchase;
        });
        if ($request->hasFile('quote')) {
            $purchase->attach($request->file('quote'), $request->user()->id);
        }

        $this->approvals->submitted($purchase->load('user'));

        return $this->done('Purchase request submitted.');
    }

    public function update(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id, 403);
        [$data, $items] = $this->validated($request);

        DB::transaction(function () use ($purchase, $data, $items) {
            abort_unless(PurchaseRequest::lockForUpdate()->find($purchase->id)->status === 'pending', 422, 'This request has already been decided.');
            $purchase->update($data);
            $purchase->items()->delete();
            $purchase->items()->createMany($items);
        });

        if ($request->hasFile('quote')) {
            $purchase->attach($request->file('quote'), $request->user()->id);
        }

        return $this->done('Purchase request changed.');
    }

    public function destroy(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id && in_array($purchase->status, ['pending', 'rejected', 'cancelled'], true), 403);
        DB::transaction(function () use ($purchase) {
            AttachmentController::purge($purchase);
            $purchase->approvals()->delete();
            $purchase->delete();
        });

        return $this->done('Purchase request deleted.');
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

    public function destroySupplier(Supplier $supplier): RedirectResponse
    {
        if ($supplier->purchaseRequests()->exists() || Asset::where('supplier_id', $supplier->id)->exists() || AssetMaintenance::where('supplier_id', $supplier->id)->exists()) {
            throw ValidationException::withMessages(['supplier' => 'This supplier is used in purchases or assets, so it has to stay.']);
        }

        $supplier->delete();

        return $this->done('Supplier removed.');
    }

    /** @return array{array<string, mixed>, Collection<int, array<string, mixed>>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'justification' => ['nullable', 'string', 'max:3000'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'project_id' => ['nullable', 'integer'],
            'quote' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')],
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

        if (! empty($data['project_id'])) {
            $this->authorize('view', Project::findOrFail($data['project_id']));
        }

        unset($data['items'], $data['quote']);

        return [[...$data, 'total' => $items->sum(fn ($i) => $i['quantity'] * $i['unit_price'])], $items];
    }

    private function supplier(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:60'],
        ]);
    }
}
