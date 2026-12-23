<?php

namespace App\Services;

use App\Mail\CandidateMail;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\Signature;
use App\Models\StockItem;
use App\Models\SupplierQuote;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Buying: from an approved request to an order, the goods that came, and a bill that matches both. */
class OrderService
{
    public function __construct(private ApprovalService $approvals) {}

    /** An order that keeps to an approved request needs no second approval. Everything else does. */
    public function submit(PurchaseOrder $order): void
    {
        $clear = DB::transaction(function () use ($order) {
            // Two orders for the same request wait for each other here.
            PurchaseRequest::lockForUpdate()->find($order->purchase_request_id);
            $order->setRawAttributes(PurchaseOrder::lockForUpdate()->findOrFail($order->id)->getAttributes(), true);
            abort_unless(in_array($order->status, ['draft', 'rejected'], true), 422, 'This order was sent for approval already.');
            $this->assertOpenSupplier($order);

            if (! $order->reason && $this->cheaper($order)) {
                throw ValidationException::withMessages(['reason' => 'Another supplier offered a lower price. Write why you choose this one.']);
            }

            $clear = $this->concerns($order) === [];
            $order->approvalSteps()->delete();
            $order->update(['status' => $clear ? 'approved' : 'pending', 'committed' => $order->total]);
            $order->record($clear ? "confirmed the order within the approved request {$order->request->number}" : 'asked for approval');
            $this->refresh($order->purchase_request_id);

            return $clear;
        });

        if (! $clear) {
            $this->approvals->submitted($order);
        }
    }

    /**
     * Why somebody has to approve this order.
     *
     * @return list<string>
     */
    public function concerns(PurchaseOrder $order): array
    {
        $request = $order->request;

        if (! $request) {
            return ['There is no purchase request.'];
        }

        if (! in_array($request->status, PurchaseRequest::BOUND, true)) {
            return ['The purchase request is not approved.'];
        }

        $why = [];
        $left = $this->left($request, $order);
        $lines = $order->items()->get();

        if ($lines->contains(fn ($l) => ! $l->purchase_item_id)) {
            $why[] = 'It has items that are not in the request.';
        }

        if ($lines->whereNotNull('purchase_item_id')->groupBy('purchase_item_id')->contains(fn ($g, $id) => $g->sum('quantity') > ($left[$id] ?? 0))) {
            $why[] = 'It has more than what was asked for.';
        }

        $others = (int) $request->orders()->whereKeyNot($order->id)->whereIn('status', [...PurchaseOrder::BOUND, 'pending'])->selectRaw('coalesce(sum(subtotal - discount), 0) as net')->value('net');

        if ($order->currency !== $request->currency || $others + $order->net() > $request->total) {
            $why[] = 'It costs more than the request: '.Money::format($order->net(), $order->currency).($others ? ' with '.Money::format($others, $request->currency).' ordered before' : '').', approved were '.Money::format($request->total, $request->currency).'.';
        }

        if ($cheaper = $this->cheaper($order)) {
            $why[] = "{$cheaper['name']} offered the same for ".Money::format($cheaper['total'], $order->currency).'.';
        }

        [$have, $need] = $this->offers($request);

        if ($have < $need) {
            $why[] = "There are {$have} offers, and the rules ask for {$need}.";
        }

        return $why;
    }

    /** @return array{int, int} offers there are, and offers the rules ask for */
    public function offers(PurchaseRequest $request): array
    {
        $rules = Setting::purchasing();
        $from = (int) $rules['quotes_from'];

        return [$request->quotes()->whereNotNull('quoted_on')->count(), $from && $request->currency === 'TZS' && $request->total >= $from ? (int) $rules['quotes'] : 0];
    }

    /** The lowest offer of another supplier for exactly these items, when it is lower. */
    private function cheaper(PurchaseOrder $order): ?array
    {
        $lines = $order->items()->get();

        if (! $order->request || $order->currency !== $order->request->currency || $lines->contains(fn ($l) => ! $l->purchase_item_id)) {
            return null;
        }

        $wanted = $lines->groupBy('purchase_item_id')->map->sum('quantity');

        return $order->request->quotes()->with('supplier:id,name,blocked_at', 'items')->whereNotNull('quoted_on')->where('supplier_id', '!=', $order->supplier_id)->get()
            ->filter(fn (SupplierQuote $q) => ! $q->supplier->blocked_at && (! $q->valid_until || $q->valid_until->gte(today())) && $wanted->keys()->diff($q->items->pluck('purchase_item_id'))->isEmpty())
            ->map(fn (SupplierQuote $q) => ['name' => $q->supplier->name, 'total' => (int) $q->items->sum(fn ($i) => $i->unit_price * ($wanted[$i->purchase_item_id] ?? 0))])
            ->where('total', '<', $order->net())->sortBy('total')->first();
    }

    /**
     * What is asked for and not ordered yet.
     *
     * @return Collection<int, int> quantity by item of the request
     */
    public function left(PurchaseRequest $request, ?PurchaseOrder $except = null): Collection
    {
        $orders = $request->orders()->whereIn('status', [...PurchaseOrder::BOUND, 'pending'])->when($except, fn ($q) => $q->whereKeyNot($except->id))->with(['items' => fn ($q) => $q->counted()])->get();
        // What a closed order did not bring can be ordered again.
        $ordered = $orders->flatMap(fn ($o) => $o->items->map(fn ($i) => ['id' => $i->purchase_item_id, 'quantity' => $o->status === 'closed' ? (int) $i->accepted : $i->quantity]))->groupBy('id')->map->sum('quantity');

        return $request->items()->get()->mapWithKeys(fn ($i) => [$i->id => max(0, $i->quantity - ($ordered[$i->id] ?? 0))]);
    }

    /** Brings the status of a request, and what it still costs beyond its orders, in line with its orders. */
    public function refresh(?int $requestId): void
    {
        $request = PurchaseRequest::find($requestId);

        if (! $request || ! in_array($request->status, PurchaseRequest::BOUND, true)) {
            return;
        }

        $orders = $request->orders()->whereIn('status', PurchaseOrder::BOUND)->pluck('status');
        $left = $this->left($request);
        $done = $orders->isNotEmpty() && $orders->diff(['received', 'closed'])->isEmpty() && $left->sum() === 0;
        $request->update([
            'status' => $request->received_at || $done ? 'received' : ($orders->isEmpty() ? 'approved' : 'ordered'),
            'committed' => match (true) {
                $orders->isEmpty() => $request->total,
                (bool) $request->received_at => 0,
                default => (int) $request->items()->get()->sum(fn ($i) => $i->unit_price * $left[$i->id]),
            },
        ]);
    }

    /** The order goes out with the signature of whoever sends it. */
    public function issue(PurchaseOrder $order, Request $request): void
    {
        DB::transaction(function () use ($order, $request) {
            $order->setRawAttributes(PurchaseOrder::lockForUpdate()->findOrFail($order->id)->getAttributes(), true);
            abort_unless($order->status === 'approved', 422, 'Only an approved order can be sent.');
            $this->assertOpenSupplier($order);
            $order->sign($request, 'issued', $order->approvalContent());
            $order->update(['status' => 'sent', 'sent_at' => now()]);
            $order->record('signed the order and sent it');
        });
        $buyer = $order->request?->user;

        if ($buyer && $buyer->id !== $request->user()->id) {
            $buyer->notify(new OfficeNotification('Your purchase was ordered', "{$order->number}, {$order->supplier->name}. Expected on {$order->expected_on?->format('j M Y')}.", $order->approvalUrl()));
        }
    }

    /** An order that did not begin yet goes back to the desk. The supplier gets it with a new revision number. */
    public function revise(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            abort_unless(in_array($locked->status, ['approved', 'sent'], true), 422, 'This order cannot be changed any more.');

            if ($order->receipts()->exists() || $order->bills()->whereNotIn('status', ['cancelled', 'rejected'])->exists()) {
                throw ValidationException::withMessages(['order' => 'Goods or a bill came for this order already. Close it and make a new one.']);
            }

            $order->update(['status' => 'draft', 'revision' => $locked->revision + ($locked->sent_at ? 1 : 0), 'sent_at' => null]);
            $order->record('took the order back to change it');
            $this->refresh($order->purchase_request_id);
        });
    }

    public function cancel(PurchaseOrder $order, string $reason): void
    {
        DB::transaction(function () use ($order, $reason) {
            $locked = PurchaseOrder::lockForUpdate()->findOrFail($order->id);
            abort_unless(in_array($locked->status, ['draft', 'pending', 'rejected', 'approved', 'sent'], true), 422, 'This order cannot be cancelled any more.');

            if ($order->bills()->whereNotIn('status', ['cancelled', 'rejected'])->exists()) {
                throw ValidationException::withMessages(['reason' => 'Cancel its bill first.']);
            }

            $order->update(['status' => 'cancelled', 'ended_reason' => $reason, 'committed' => 0]);
            $order->record("cancelled the order: {$reason}");
            $this->refresh($order->purchase_request_id);
        });
    }

    /** The rest will not come. The company is bound only to what it accepted. */
    public function close(PurchaseOrder $order, string $reason): void
    {
        DB::transaction(function () use ($order, $reason) {
            abort_unless(PurchaseOrder::lockForUpdate()->findOrFail($order->id)->status === 'partly_received', 422, 'Only an order that came in part can be closed. Cancel it when nothing came.');
            $net = (int) $order->items()->counted()->get()->sum(fn ($i) => $i->accepted * $i->unit_price);
            $net -= intdiv($net * $order->discount_basis_points + 5000, 10000);
            $order->update(['status' => 'closed', 'ended_reason' => $reason, 'committed' => $net + intdiv($net * $order->tax_basis_points + 5000, 10000)]);
            $order->record("closed the order: {$reason}");
            $this->refresh($order->purchase_request_id);
        });
    }

    /** @param array{received_on: string, delivery_note: ?string, notes: ?string, lines: array<int, array{accepted: int, rejected: int, reason: ?string}>} $data lines by item of the order */
    public function receive(PurchaseOrder $order, array $data, Request $request): GoodsReceipt
    {
        $by = $request->user();
        [$receipt, $low] = DB::transaction(function () use ($order, $data, $request, $by) {
            $order->setRawAttributes(PurchaseOrder::lockForUpdate()->findOrFail($order->id)->getAttributes(), true);
            abort_unless(in_array($order->status, PurchaseOrder::COMING, true), 422, 'Nothing is expected for this order.');
            $items = $order->items()->counted()->get()->keyBy('id');
            $lines = [];

            foreach ($data['lines'] as $id => $l) {
                [$accepted, $rejected] = [(int) ($l['accepted'] ?? 0), (int) ($l['rejected'] ?? 0)];
                $item = $items[$id] ?? null;

                if (! $item || $accepted + $rejected === 0) {
                    continue;
                }

                if ($accepted > $item->quantity - $item->accepted) {
                    throw ValidationException::withMessages(["lines.{$id}.accepted" => 'Only '.($item->quantity - $item->accepted).' are still expected. Reject what is too much.']);
                }

                if ($rejected && blank($l['reason'] ?? null)) {
                    throw ValidationException::withMessages(["lines.{$id}.reason" => 'Write what is wrong with the rejected ones.']);
                }

                $lines[] = ['purchase_order_item_id' => $id, 'accepted' => $accepted, 'rejected' => $rejected, 'reason' => $rejected ? $l['reason'] : null];
            }

            if (! $lines) {
                throw ValidationException::withMessages(['lines' => 'Enter how many came.']);
            }

            $receipt = $order->receipts()->create(['number' => GoodsReceipt::nextNumber(), 'user_id' => $by->id, 'received_on' => $data['received_on'], 'delivery_note' => $data['delivery_note'] ?? null, 'notes' => $data['notes'] ?? null]);
            $receipt->items()->createMany($lines);

            if ($request->filled('signature')) {
                $receipt->sign($request, 'received', $receipt->content());
            }

            $low = $this->stock($receipt, 1, $by);
            $this->recount($order, $receipt);
            $order->record("received goods, {$receipt->number}");

            return [$receipt, $low];
        }, 3);

        StockItem::warnAbout($low);
        $rejected = (int) $receipt->items()->sum('rejected');
        $text = "{$order->number}, {$order->supplier->name}".($rejected ? ". Rejected: {$rejected}." : '.');
        $people = User::active()->whereKey(array_diff([$order->user_id, $order->request?->user_id], [$by->id, null]))->get();
        Notification::send($people, new OfficeNotification($order->status === 'received' ? 'An order came in full' : 'A part of an order came', $text, $order->approvalUrl()));

        return $receipt;
    }

    /** A delivery that was entered wrong. It stays in the list, but no longer counts. */
    public function undo(GoodsReceipt $receipt, User $by): void
    {
        $order = $receipt->order;
        $low = DB::transaction(function () use ($receipt, $order, $by) {
            $order->setRawAttributes(PurchaseOrder::lockForUpdate()->findOrFail($order->id)->getAttributes(), true);
            abort_if(GoodsReceipt::lockForUpdate()->findOrFail($receipt->id)->cancelled_at || $order->status === 'closed', 422, 'This delivery cannot be undone any more.');
            $items = $order->items()->counted()->get()->keyBy('id');

            if ($receipt->items->contains(fn ($l) => $items[$l->purchase_order_item_id]->accepted - $l->accepted < $items[$l->purchase_order_item_id]->billed)) {
                throw ValidationException::withMessages(['receipt' => 'There is a bill for these goods. Cancel the bill first.']);
            }

            $receipt->update(['cancelled_at' => now(), 'cancelled_by' => $by->id]);
            $low = $this->stock($receipt, -1, $by);
            $this->recount($order);
            $order->record("undid the delivery {$receipt->number}");

            return $low;
        }, 3);
        StockItem::warnAbout($low);
    }

    /** @return list<StockItem> items that fell to their minimum */
    private function stock(GoodsReceipt $receipt, int $sign, User $by): array
    {
        $low = [];

        foreach ($receipt->items()->with('line.stockItem')->where('accepted', '>', 0)->get() as $l) {
            if ($l->line->stockItem?->move('received', $sign * $l->accepted, $by, $receipt->number.($sign < 0 ? ' undone' : ''))) {
                $low[] = $l->line->stockItem;
            }
        }

        return $low;
    }

    private function recount(PurchaseOrder $order, ?GoodsReceipt $last = null): void
    {
        $items = $order->items()->counted()->get();
        $all = $items->every(fn ($i) => $i->accepted >= $i->quantity);
        $order->update([
            'status' => $all ? 'received' : ($items->sum('accepted') > 0 ? 'partly_received' : 'sent'),
            // The day on which the last goods came, not the day somebody typed it in.
            'completed_on' => $all ? ($order->receipts()->whereNull('cancelled_at')->max('received_on') ?? $last?->received_on) : null,
        ]);
        $this->refresh($order->purchase_request_id);
    }

    /**
     * Compares a bill with the order and with what was accepted. Nothing different means it may be paid.
     *
     * @return list<string>
     */
    public function differences(Bill $bill): array
    {
        $order = $bill->order;

        if (! $order) {
            return [];
        }

        $why = [];
        $lines = $order->items()->counted()->get()->keyBy('id');
        $others = BillItem::join('bills', 'bills.id', '=', 'bill_items.bill_id')->where('bills.id', '!=', $bill->id)->whereNotIn('bills.status', ['cancelled', 'rejected'])->whereIn('purchase_order_item_id', $lines->keys())
            ->groupBy('purchase_order_item_id')->selectRaw('purchase_order_item_id as line, sum(quantity) as quantity')->toBase()->pluck('quantity', 'line');
        $money = fn (int $n) => Money::format($n, $bill->currency);

        foreach ($bill->items()->orderBy('id')->get()->groupBy('purchase_order_item_id') as $id => $items) {
            $line = $lines[$id] ?? null;

            if (! $line) {
                array_push($why, ...$items->map(fn ($i) => "{$i->description}: not in the order."));

                continue;
            }

            $billed = (int) $items->sum('quantity') + (int) ($others[$id] ?? 0);

            if ($billed > $line->accepted) {
                $why[] = "{$line->description}: {$billed} billed, {$line->accepted} accepted.";
            }

            if (($price = $items->max('unit_price')) > $line->unit_price) {
                $why[] = "{$line->description}: price {$money($price)}, ordered at {$money($line->unit_price)}.";
            }
        }

        if ($bill->discount_basis_points < $order->discount_basis_points) {
            $why[] = 'The discount is smaller than in the order.';
        }

        if ($bill->tax_basis_points > $order->tax_basis_points) {
            $why[] = 'The tax is '.($bill->tax_basis_points / 100).'%, in the order '.($order->tax_basis_points / 100).'%.';
        }

        $counters = $order->receipts()->whereNull('cancelled_at')->distinct()->pluck('user_id');

        if ($counters->isNotEmpty() && $counters->diff([$bill->user_id])->isEmpty()) {
            $why[] = 'The same person counted the goods and entered the bill.';
        }

        return $why;
    }

    public function pdf(PurchaseOrder $order): \Barryvdh\DomPDF\PDF
    {
        $order->load('supplier', 'items', 'user:id,name,job_title', 'request');
        // An order within its request was approved with the request.
        $steps = $order->approvalSteps()->with('approval.signatures', 'approval.decider:id,name,job_title')->where('status', 'approved')->get();
        $steps = $steps->isEmpty() && $order->request ? $order->request->approvalSteps()->with('approval.signatures', 'approval.decider:id,name,job_title')->where('status', 'approved')->get() : $steps;
        $issued = $order->signatures()->latest('id')->first();

        return Pdf::loadView('pdf.purchase-order', [
            'order' => $order, 'company' => Setting::company(), 'steps' => in_array($order->status, PurchaseOrder::BOUND, true) ? $steps : collect(),
            'issued' => $issued instanceof Signature && $order->sent_at ? $issued->setRelation('signable', $order) : null,
        ]);
    }

    public function quotePdf(SupplierQuote $quote): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.quote-request', ['quote' => $quote->load('supplier', 'request.items'), 'company' => Setting::company()]);
    }

    /** Emails a PDF to a supplier. False when the mail server did not take it. */
    public function email(string $to, string $subject, string $text, string $pdf, string $file): bool
    {
        try {
            Mail::to($to)->send(new CandidateMail($subject, $text, pdf: $pdf, file: $file));
        } catch (TransportExceptionInterface $e) {
            report($e);

            return false;
        }

        return true;
    }

    /**
     * How suppliers do: what was ordered, whether it came in time, and how much of it was sent back.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function scores(?int $year = null, ?int $supplierId = null): Collection
    {
        $orders = PurchaseOrder::with('supplier:id,name')->whereIn('status', PurchaseOrder::BOUND)->when($year, fn ($q) => $q->whereYear('created_at', $year))->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))->get();
        $came = DB::table('goods_receipt_items')->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_id')->whereNull('cancelled_at')->whereIn('purchase_order_id', $orders->pluck('id'))
            ->groupBy('purchase_order_id')->selectRaw('purchase_order_id as id, sum(accepted) as accepted, sum(rejected) as rejected')->get()->keyBy('id');

        return $orders->groupBy('supplier_id')->map(function ($g) use ($came) {
            $judged = $g->filter(fn ($o) => $o->expected_on && ($o->completed_on || $o->isLate() || $o->status === 'closed'));
            [$accepted, $rejected] = [$g->sum(fn ($o) => (int) ($came[$o->id]->accepted ?? 0)), $g->sum(fn ($o) => (int) ($came[$o->id]->rejected ?? 0))];

            return [
                'id' => $g[0]->supplier_id, 'name' => $g[0]->supplier->name, 'orders' => $g->count(), 'open' => $g->whereIn('status', PurchaseOrder::COMING)->count(),
                'totals' => $g->groupBy('currency')->map(fn ($o, $c) => ['currency' => $c, 'amount' => (int) $o->sum('committed')])->values(),
                'on_time' => $judged->isEmpty() ? null : (int) round($judged->filter(fn ($o) => $o->completed_on && $o->completed_on->lte($o->expected_on))->count() / $judged->count() * 100),
                'rejected' => $accepted + $rejected ? round($rejected / ($accepted + $rejected) * 100, 1) : null,
            ];
        })->sortByDesc(fn ($s) => $s['orders'])->values();
    }

    private function assertOpenSupplier(PurchaseOrder $order): void
    {
        if ($order->supplier()->value('blocked_at')) {
            throw ValidationException::withMessages(['supplier_id' => 'This supplier is blocked.']);
        }
    }
}
