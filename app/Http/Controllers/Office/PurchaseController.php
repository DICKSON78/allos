<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
            'purchases' => PurchaseRequest::with('user:id,name', 'supplier:id,name', 'project:id,name', 'attachments', 'items', 'approvals.decider:id,name', 'bills:id,purchase_request_id,number,status')
                ->when(! $all, fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(30),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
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
}
