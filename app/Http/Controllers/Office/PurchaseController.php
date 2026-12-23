<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Services\ApprovalService;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** What people ask the office to buy. */
class PurchaseController extends Controller
{
    public function __construct(private ApprovalService $approvals, private OrderService $orders) {}

    private const FILTERS = ['pending', 'approved', 'ordered', 'received', 'rejected', 'cancelled'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filter = $request->validate(['status' => ['nullable', Rule::in(self::FILTERS)], 'q' => ['nullable', 'string', 'max:100']]);

        return Inertia::render('office/purchases/index', [
            'purchases' => PurchaseRequest::visibleTo($user)->with('user:id,name', 'supplier:id,name', 'project:id,name', 'approvals.decider:id,name', 'approvalSteps', 'orders:id,purchase_request_id,number,status', 'bills:id,purchase_request_id,number,status')->withCount('items')
                ->when($filter['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filter['q'] ?? null, fn ($q, $text) => $q->where(fn ($q) => $q->whereLike('title', "%{$text}%")->orWhereLike('number', "%{$text}%")->orWhereHas('items', fn ($i) => $i->whereLike('description', "%{$text}%"))))
                ->latest('id')->paginate(30)->withQueryString(),
            'filter' => $filter, 'filters' => self::FILTERS, ...$this->choices($request),
        ]);
    }

    public function show(Request $request, PurchaseRequest $purchase): Response
    {
        $this->assertVisible($request, $purchase);
        $purchase->load('user:id,name', 'supplier:id,name', 'project:id,name', 'receiver:id,name', 'items', 'attachments.user:id,name', 'approvals.decider:id,name', 'approvalSteps', 'activities.user:id,name', 'orders.supplier:id,name', 'bills.supplier:id,name');
        $quotes = $purchase->quotes()->with('supplier:id,name,email,blocked_at', 'items', 'attachments')->get();
        [$have, $need] = $this->orders->offers($purchase);

        return Inertia::render('office/purchases/show', [
            'purchase' => [...$purchase->toArray(), 'left' => $this->orders->left($purchase), 'bills' => $request->user()->can('spending.approve') || $request->user()->can('finance.manage') ? $purchase->bills->map(fn ($b) => [...$b->only('id', 'number', 'currency', 'total', 'supplier'), 'display_status' => $b->displayStatus()]) : []],
            'quotes' => $quotes->map(fn (SupplierQuote $q) => [...$q->toArray(), 'total' => $q->totalFor($purchase->items), 'complete' => $q->covers($purchase->items), 'prices' => $q->items->pluck('unit_price', 'purchase_item_id')]),
            'offers' => ['have' => $have, 'need' => $need], 'canMail' => Setting::canSendMail(), ...$this->choices($request),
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
            $purchase->record('asked for the purchase');

            return $purchase;
        }, 3);
        if ($request->hasFile('quote')) {
            $purchase->attach($request->file('quote'), $request->user()->id);
        }

        $this->approvals->submitted($purchase->load('user'));

        return $this->done('Purchase request submitted.', "/office/purchases/{$purchase->id}");
    }

    public function update(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id, 403);
        [$data, $items] = $this->validated($request);

        DB::transaction(function () use ($purchase, $data, $items) {
            abort_unless(PurchaseRequest::lockForUpdate()->find($purchase->id)->status === 'pending', 422, 'This request has already been decided.');
            $purchase->update($data);
            $this->replaceItems($purchase, $items);
            $purchase->record('changed the request');
        });

        if ($request->hasFile('quote')) {
            $purchase->attach($request->file('quote'), $request->user()->id);
        }

        $this->approvals->changed($purchase);

        return $this->done('Purchase request changed.');
    }

    public function destroy(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id && in_array($purchase->status, ['pending', 'rejected', 'cancelled'], true) && $purchase->orders()->doesntExist(), 403);
        DB::transaction(function () use ($purchase) {
            AttachmentController::purge($purchase);
            $purchase->quotes()->get()->each(fn (SupplierQuote $q) => AttachmentController::purge($q));
            $purchase->delete();
        });

        return $this->done('Purchase request deleted.', '/office/purchases');
    }

    public function decide(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $this->approvals->decide($purchase, $request);

        return $this->done('Decision saved.');
    }

    /** The requester takes a waiting request back. An approved one can still be dropped before anything is ordered. */
    public function cancel(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        if ($purchase->status === 'pending') {
            $this->approvals->cancel($purchase, $request->user());
        } else {
            abort_unless($purchase->user_id === $request->user()->id || $request->user()->can('finance.manage'), 403);
            DB::transaction(function () use ($purchase) {
                abort_unless(PurchaseRequest::lockForUpdate()->find($purchase->id)->status === 'approved', 422, 'This request cannot be cancelled any more.');

                if ($purchase->orders()->whereNotIn('status', ['cancelled', 'rejected'])->exists() || $purchase->bills()->whereNotIn('status', ['cancelled', 'rejected'])->exists()) {
                    throw ValidationException::withMessages(['purchase' => 'There is an order or a bill for this request. Cancel that first.']);
                }

                $purchase->update(['status' => 'cancelled']);
            });
        }

        $purchase->record('cancelled the request');

        return $this->done('Request cancelled.');
    }

    /** Bought without an order, for example in a shop, or nothing more to order. */
    public function finish(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id || $request->user()->can('finance.manage'), 403);
        DB::transaction(function () use ($request, $purchase) {
            $locked = PurchaseRequest::lockForUpdate()->find($purchase->id);
            abort_unless(in_array($locked->status, ['approved', 'ordered'], true), 422, 'This request is not open.');

            if ($purchase->orders()->whereIn('status', ['draft', 'pending', 'approved', ...PurchaseOrder::COMING])->exists()) {
                throw ValidationException::withMessages(['purchase' => 'An order for this request is still open.']);
            }

            $purchase->update(['received_by' => $request->user()->id, 'received_at' => now()]);
            $purchase->record($locked->status === 'approved' ? 'received it without an order' : 'said that nothing more is needed');
            $this->orders->refresh($purchase->id);
        });

        return $this->done('Saved.');
    }

    public function attach(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id || $request->user()->can('finance.manage'), 403);
        $purchase->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    /** What was read before the decision stays. */
    public function detach(Request $request, PurchaseRequest $purchase, int $file): RedirectResponse
    {
        abort_unless($purchase->user_id === $request->user()->id && $purchase->status === 'pending', 403, 'Files stay after the decision.');
        AttachmentController::remove($purchase->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    private function assertVisible(Request $request, PurchaseRequest $purchase): void
    {
        abort_unless(PurchaseRequest::visibleTo($request->user())->whereKey($purchase->id)->exists(), 403);
    }

    /** Items with the same name keep their row, so the prices of suppliers stay with them. */
    private function replaceItems(PurchaseRequest $purchase, Collection $items): void
    {
        $old = $purchase->items()->get();

        foreach ($items as $item) {
            $at = $old->search(fn ($o) => $o->description === $item['description']);

            if ($at === false) {
                $purchase->items()->create($item);
            } else {
                $old->pull($at)->update($item);
            }
        }

        $purchase->items()->whereKey($old->pluck('id'))->delete();
    }

    private function choices(Request $request): array
    {
        return [
            'suppliers' => Supplier::open()->orderBy('name')->get(['id', 'name', 'email']), 'currencies' => config('office.currencies'),
            'projects' => Project::visibleTo($request->user())->where('is_template', false)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /** @return array{array<string, mixed>, Collection<int, array<string, mixed>>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'justification' => ['nullable', 'string', 'max:3000'],
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->whereNull('blocked_at')], 'needed_by' => ['nullable', 'date'],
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
