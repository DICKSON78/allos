<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Concerns\PricesLines;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\GoodsReceipt;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Rules\SignatureRule;
use App\Services\ApprovalService;
use App\Services\OrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Orders to suppliers, and the goods that come for them. */
class PurchaseOrderController extends Controller
{
    use PricesLines;

    private const FILTERS = ['draft', 'pending', 'approved', 'sent', 'partly_received', 'late', 'received', 'closed', 'cancelled'];

    public function __construct(private OrderService $orders, private ApprovalService $approvals) {}

    public function index(Request $request): Response
    {
        $filter = $request->validate(['status' => ['nullable', Rule::in(self::FILTERS)], 'q' => ['nullable', 'string', 'max:100']]);

        return Inertia::render('office/purchases/orders', [
            'orders' => PurchaseOrder::visibleTo($request->user())->with('supplier:id,name', 'request:id,number,title', 'project:id,name')
                ->when($filter['status'] ?? null, fn ($q, $s) => $s === 'late' ? $q->late() : $q->where('status', $s))
                ->when($filter['q'] ?? null, fn ($q, $text) => $q->where(fn ($q) => $q->whereLike('number', "%{$text}%")->orWhereHas('supplier', fn ($s) => $s->whereLike('name', "%{$text}%"))->orWhereHas('items', fn ($i) => $i->whereLike('description', "%{$text}%"))))
                ->latest('id')->paginate(30)->withQueryString()->through(fn (PurchaseOrder $o) => [...$o->only('id', 'number', 'supplier', 'request', 'project', 'currency', 'total', 'status', 'created_at'), 'expected_on' => $o->expected_on?->toDateString(), 'late' => $o->isLate()]),
            'filter' => $filter, 'filters' => self::FILTERS,
        ]);
    }

    public function show(Request $request, PurchaseOrder $order): Response
    {
        $this->assertVisible($request, $order);
        $user = $request->user();
        $money = $user->can('spending.approve') || $user->can('finance.manage');
        $order->load(['supplier', 'request:id,number,title,user_id', 'project:id,name', 'department:id,name', 'user:id,name', 'items' => fn ($q) => $q->counted()->with('stockItem:id,name,unit'), 'attachments.user:id,name', 'approvals.decider:id,name', 'approvalSteps', 'activities.user:id,name',
            'receipts' => fn ($q) => $q->with('user:id,name', 'canceller:id,name', 'items.line:id,description', 'attachments', 'signatures')->latest('id'), 'bills', 'signatures']);

        return Inertia::render('office/purchases/order', [
            'order' => [...$order->toArray(), 'late' => $order->isLate(), 'bills' => $money ? $order->bills->map(fn ($b) => [...$b->only('id', 'number', 'currency', 'total', 'supplier_reference'), 'display_status' => $b->displayStatus()]) : []],
            'concerns' => in_array($order->status, ['draft', 'pending', 'rejected'], true) ? $this->orders->concerns($order) : [], 'canReceive' => $order->mayReceive($user), 'canMail' => Setting::canSendMail(),
        ]);
    }

    public function create(Request $request): Response
    {
        $data = $request->validate(['request' => ['nullable', 'integer'], 'supplier' => ['nullable', 'integer'], 'copy' => ['nullable', 'integer']]);
        $from = ['terms' => Setting::purchasing()['order_terms'], 'deliver_to' => str_replace("\n", ' ', (string) Setting::company()['address'])];

        if (! empty($data['request'])) {
            $purchase = PurchaseRequest::with('items', 'user:id,department_id', 'quotes.items')->whereIn('status', ['approved', 'ordered'])->findOrFail($data['request']);
            $quote = $purchase->quotes->firstWhere('supplier_id', $data['supplier'] ?? $purchase->supplier_id);
            $prices = $quote?->quoted_on ? $quote->items->pluck('unit_price', 'purchase_item_id') : null;
            $left = $this->orders->left($purchase);
            $from = [
                ...$from, 'supplier_id' => $data['supplier'] ?? $purchase->supplier_id, 'project_id' => $purchase->project_id, 'department_id' => $purchase->user->department_id, 'currency' => $purchase->currency,
                'expected_on' => $quote?->delivery_days !== null ? today()->addDays($quote->delivery_days)->toDateString() : ($purchase->needed_by?->isFuture() ? $purchase->needed_by->toDateString() : null),
                // Only what this supplier has, at their price.
                'items' => $purchase->items->filter(fn ($i) => $left[$i->id] > 0 && (! $prices || isset($prices[$i->id])))->map(fn ($i) => ['purchase_item_id' => $i->id, 'stock_item_id' => null, 'description' => $i->description, 'quantity' => $left[$i->id], 'unit_price' => $prices[$i->id] ?? $i->unit_price])->values(),
            ];

            return $this->form(null, $from, $purchase);
        }

        if (! empty($data['copy'])) {
            $old = PurchaseOrder::with('items')->findOrFail($data['copy']);
            $from = [...$from, ...$old->only('supplier_id', 'project_id', 'department_id', 'currency', 'discount_basis_points', 'tax_basis_points', 'deliver_to', 'terms'), 'items' => $old->items->map(fn ($i) => [...$i->only('stock_item_id', 'description', 'quantity', 'unit_price'), 'purchase_item_id' => null])];
        }

        return $this->form(null, [...$from, ...array_filter(['supplier_id' => $data['supplier'] ?? null])], null);
    }

    public function edit(PurchaseOrder $order): Response
    {
        $this->assertDraft($order);

        return $this->form($order->load('items'), null, $order->request()->with('items', 'quotes.items')->first());
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $request->validate(['purchase_request_id' => ['nullable', 'integer']])['purchase_request_id'] ?? null;
        $purchase = $id ? PurchaseRequest::whereIn('status', ['approved', 'ordered'])->find($id) : null;

        if ($id && ! $purchase) {
            throw ValidationException::withMessages(['purchase_request_id' => 'Only an approved request can be ordered.']);
        }

        [$data, $items] = $this->validated($request, $purchase);
        $order = DB::transaction(function () use ($data, $items, $request, $purchase) {
            $order = PurchaseOrder::create([...$data, 'number' => PurchaseOrder::nextNumber(), 'purchase_request_id' => $purchase?->id, 'user_id' => $request->user()->id, 'status' => 'draft']);
            $order->items()->createMany($items);
            $order->record('wrote the order');

            return $order;
        }, 3);

        return $this->saved($request, $order);
    }

    public function update(Request $request, PurchaseOrder $order): RedirectResponse
    {
        [$data, $items] = $this->validated($request, $order->request);
        DB::transaction(function () use ($order, $data, $items) {
            $this->assertDraft(PurchaseOrder::lockForUpdate()->findOrFail($order->id));
            $order->update([...$data, 'status' => 'draft']);
            $order->items()->delete();
            $order->items()->createMany($items);
            $order->record('changed the order');
        });

        return $this->saved($request, $order);
    }

    /** Only an order that never left the desk can go. */
    public function destroy(PurchaseOrder $order): RedirectResponse
    {
        abort_unless($order->status === 'draft' && ! $order->revision, 422, 'This order can only be cancelled.');
        DB::transaction(function () use ($order) {
            AttachmentController::purge($order);
            $order->delete();
        });

        return $this->done('Order deleted.', '/office/purchases/orders');
    }

    public function submit(PurchaseOrder $order): RedirectResponse
    {
        $this->orders->submit($order);

        return $this->done($order->status === 'approved' ? 'The order is within the approved request. Sign it and send it.' : 'The order waits for approval.');
    }

    /** Takes a waiting order back to change it. */
    public function withdraw(PurchaseOrder $order): RedirectResponse
    {
        DB::transaction(function () use ($order) {
            abort_unless(PurchaseOrder::lockForUpdate()->findOrFail($order->id)->status === 'pending', 422, 'This order is not waiting.');
            $order->approvalSteps()->delete();
            $order->update(['status' => 'draft']);
            $order->record('took the order back');
            $this->orders->refresh($order->purchase_request_id);
        });

        return $this->done('The order is a draft again.');
    }

    public function decide(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->approvals->decide($order, $request);

        return $this->done('Decision saved.');
    }

    public function issue(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate(['signature' => ['required', new SignatureRule], 'email' => ['boolean'], 'to' => ['nullable', 'required_if:email,true', 'email', 'max:255'], 'message' => ['nullable', 'string', 'max:3000']], ['signature.required' => 'Please sign first.', 'to.required_if' => 'Enter the email address.']);
        $mail = $data['email'] ?? false;

        if ($mail && ! Setting::canSendMail()) {
            throw ValidationException::withMessages(['email' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        $this->orders->issue($order, $request);

        if ($mail && ! $this->send($order, $data['to'], $data['message'] ?? null)) {
            throw ValidationException::withMessages(['email' => 'The order is signed, but the email could not be sent. Try again with "Email", or download the PDF.']);
        }

        return $this->done($mail ? "Order sent to {$data['to']}." : 'Order signed. Download the PDF for the supplier.');
    }

    public function email(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:255'], 'message' => ['nullable', 'string', 'max:3000']]);
        abort_unless($order->sent_at, 422, 'Sign the order first.');

        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['to' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        if (! $this->send($order, $data['to'], $data['message'] ?? null)) {
            throw ValidationException::withMessages(['to' => 'The email could not be sent. Check the mail settings and try again.']);
        }

        return $this->done("Order sent to {$data['to']}.");
    }

    public function revise(PurchaseOrder $order): RedirectResponse
    {
        $this->orders->revise($order);

        return $this->done('Change the order now, then send it again.', "/office/purchases/orders/{$order->id}/edit");
    }

    public function cancel(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $sent = (bool) $order->sent_at;
        $this->orders->cancel($order, $request->validate(['reason' => ['required', 'string', 'max:240']])['reason']);

        return $this->done($sent ? 'Order cancelled. Tell the supplier: the PDF now says that it is cancelled.' : 'Order cancelled.');
    }

    public function close(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->orders->close($order, $request->validate(['reason' => ['required', 'string', 'max:240']])['reason']);

        return $this->done('Order closed.');
    }

    public function pdf(Request $request, PurchaseOrder $order): \Illuminate\Http\Response
    {
        $this->assertVisible($request, $order);

        return $this->orders->pdf($order)->download("{$order->number}.pdf");
    }

    public function receipts(Request $request): Response
    {
        return Inertia::render('office/purchases/receipts', [
            'receipts' => GoodsReceipt::whereHas('order', fn ($q) => $q->visibleTo($request->user()))->with('order:id,number,supplier_id', 'order.supplier:id,name', 'user:id,name', 'items.line:id,description')->latest('received_on')->latest('id')->paginate(30),
            'expected' => PurchaseOrder::visibleTo($request->user())->whereIn('status', PurchaseOrder::COMING)->with('supplier:id,name', 'request:id,user_id')->orderBy('expected_on')->get()
                ->map(fn ($o) => [...$o->only('id', 'number', 'supplier', 'status'), 'expected_on' => $o->expected_on?->toDateString(), 'late' => $o->isLate(), 'mine' => $o->mayReceive($request->user())]),
        ]);
    }

    public function receive(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->assertVisible($request, $order);
        abort_unless($order->mayReceive($request->user()), 403);
        $data = $request->validate([
            'received_on' => ['required', 'date', 'before_or_equal:today'], 'delivery_note' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:1000'], 'file' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')],
            'signature' => ['nullable', new SignatureRule], 'lines' => ['required', 'array'], 'lines.*.accepted' => ['nullable', 'integer', 'between:0,100000'], 'lines.*.rejected' => ['nullable', 'integer', 'between:0,100000'], 'lines.*.reason' => ['nullable', 'string', 'max:255'],
        ]);
        $receipt = $this->orders->receive($order, $data, $request);

        if ($request->hasFile('file')) {
            $receipt->attach($request->file('file'), $request->user()->id);
        }

        return $this->done("Saved as {$receipt->number}.");
    }

    /** By whoever entered it, or finance. */
    public function undoReceipt(Request $request, GoodsReceipt $receipt): RedirectResponse
    {
        abort_unless($receipt->user_id === $request->user()->id || $request->user()->can('finance.manage'), 403);
        $this->orders->undo($receipt->load('order', 'items'), $request->user());

        return $this->done('The delivery no longer counts.');
    }

    public function receiptPdf(Request $request, GoodsReceipt $receipt): \Illuminate\Http\Response
    {
        $this->assertVisible($request, $receipt->order);

        return Pdf::loadView('pdf.goods-received', ['receipt' => $receipt->load('order.supplier', 'user:id,name,job_title', 'items.line', 'signatures'), 'company' => Setting::company()])->download("{$receipt->number}.pdf");
    }

    public function attach(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $order->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(PurchaseOrder $order, int $file): RedirectResponse
    {
        AttachmentController::remove($order->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    private function send(PurchaseOrder $order, string $to, ?string $message): bool
    {
        $company = Setting::company()['name'];
        $cancelled = $order->status === 'cancelled';
        $text = "Dear {$order->supplier->name},\n\n".($message ?: ($cancelled ? "Our purchase order {$order->number} is cancelled. The document is attached." : "Please find our purchase order {$order->number} attached.".($order->expected_on ? " We expect the delivery by {$order->expected_on->format('j M Y')}." : '').' Please confirm that you received it.'));

        if (! $this->orders->email($to, "Purchase order {$order->number} from {$company}".($cancelled ? ': cancelled' : ''), $text, $this->orders->pdf($order)->output(), "{$order->number}.pdf")) {
            return false;
        }

        $order->record("emailed the order to {$to}");

        return true;
    }

    private function saved(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $page = "/office/purchases/orders/{$order->id}";

        if (! $request->boolean('submit')) {
            return $this->done('Draft saved.', $page);
        }

        try {
            $this->orders->submit($order);
        } catch (ValidationException $e) {
            // The draft is saved, so the form continues with it.
            return redirect("{$page}/edit")->withErrors($e->errors());
        }

        return $this->done($order->status === 'approved' ? 'The order is within the approved request. Sign it and send it.' : 'The order waits for approval.', $page);
    }

    private function assertVisible(Request $request, PurchaseOrder $order): void
    {
        abort_unless(PurchaseOrder::visibleTo($request->user())->whereKey($order->id)->exists(), 403);
    }

    private function assertDraft(PurchaseOrder $order): void
    {
        abort_unless(in_array($order->status, ['draft', 'rejected'], true), 422, 'Take the order back before you change it.');
    }

    private function form(?PurchaseOrder $order, ?array $from, ?PurchaseRequest $purchase): Response
    {
        return Inertia::render('office/purchases/order-form', [
            'order' => $order, 'from' => $from,
            'purchase' => $purchase ? [
                ...$purchase->only('id', 'number', 'title', 'currency', 'total'), 'left' => $this->orders->left($purchase, $order), 'items' => $purchase->items,
                'quotes' => $purchase->quotes->whereNotNull('quoted_on')->map(fn ($q) => ['supplier_id' => $q->supplier_id, 'prices' => $q->items->pluck('unit_price', 'purchase_item_id')])->values(),
            ] : null,
            'suppliers' => Supplier::open()->orderBy('name')->get(['id', 'name', 'payment_days']), 'projects' => Project::where('is_template', false)->orderBy('name')->get(['id', 'name']), 'departments' => Department::orderBy('name')->get(['id', 'name']),
            'stock' => StockItem::orderBy('name')->get(['id', 'name', 'unit']), 'currencies' => config('office.currencies'),
        ]);
    }

    /** @return array{array<string, mixed>, list<array<string, mixed>>} */
    private function validated(Request $request, ?PurchaseRequest $purchase): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->whereNull('blocked_at')], 'project_id' => ['nullable', 'exists:projects,id'], 'department_id' => ['nullable', 'exists:departments,id'],
            'expected_on' => ['required', 'date'], 'deliver_to' => ['nullable', 'string', 'max:255'], 'terms' => ['nullable', 'string', 'max:3000'], 'notes' => ['nullable', 'string', 'max:3000'], 'reason' => ['nullable', 'string', 'max:500'],
            ...$this->lineRules(), 'items.*.stock_item_id' => ['nullable', 'exists:stock_items,id'],
            'items.*.purchase_item_id' => ['nullable', Rule::exists('purchase_items', 'id')->where('purchase_request_id', $purchase?->id)],
        ]);

        if ($purchase && $data['currency'] !== $purchase->currency) {
            throw ValidationException::withMessages(['currency' => "The request is in {$purchase->currency}."]);
        }

        $lines = array_values($data['items']);
        [$data, $items] = $this->priced($data);

        return [$data, array_map(fn ($item, $l) => [...$item, 'purchase_item_id' => $l['purchase_item_id'] ?? null, 'stock_item_id' => $l['stock_item_id'] ?? null], $items, $lines)];
    }
}
