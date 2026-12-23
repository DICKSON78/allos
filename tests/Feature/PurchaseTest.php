<?php

namespace Tests\Feature;

use App\Mail\CandidateMail;
use App\Models\Bill;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\Signature;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FinanceReport;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $finance;

    private User $manager;

    private Supplier $shop;

    private Supplier $other;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$this->staff, $this->finance, $this->manager] = [$this->person(), $this->person('Finance'), $this->person('Manager')];
        [$this->shop, $this->other] = [Supplier::create(['name' => 'Shop', 'email' => 'shop@example.com', 'payment_days' => 14]), Supplier::create(['name' => 'Other', 'email' => 'other@example.com'])];
    }

    /** 10 chairs at 50,000 and 2 tables at 200,000: 900,000 in all. */
    private function approved(): PurchaseRequest
    {
        $this->actingAs($this->staff)->post('/office/purchases', ['title' => 'Furniture', 'currency' => 'TZS', 'items' => [['description' => 'Chair', 'quantity' => 10, 'unit_price' => '50,000'], ['description' => 'Table', 'quantity' => 2, 'unit_price' => '200,000']]])->assertSessionHasNoErrors();
        $purchase = PurchaseRequest::latest('id')->first();
        $this->actingAs($this->manager)->post("/office/purchases/{$purchase->id}/decide", ['approve' => true])->assertSessionHasNoErrors();

        return $purchase->refresh();
    }

    /** @param array<int, array{int, string}> $lines quantity and price by item of the request */
    private function body(PurchaseRequest $p, array $lines, array $more = []): array
    {
        $names = $p->items->pluck('description', 'id');

        return [
            'purchase_request_id' => $p->id, 'supplier_id' => $this->shop->id, 'currency' => 'TZS', 'tax_percent' => 18, 'expected_on' => today()->addDays(7)->toDateString(), 'submit' => true,
            'items' => collect($lines)->map(fn ($l, $id) => ['purchase_item_id' => $id, 'description' => $names[$id], 'quantity' => $l[0], 'unit_price' => $l[1]])->values()->all(), ...$more,
        ];
    }

    private function order(PurchaseRequest $p, array $lines, array $more = []): PurchaseOrder
    {
        $this->actingAs($this->finance)->post('/office/purchases/orders', $this->body($p, $lines, $more))->assertSessionHasNoErrors();

        return PurchaseOrder::latest('id')->first();
    }

    private function sign(PurchaseOrder $order): PurchaseOrder
    {
        $this->actingAs($this->finance)->post("/office/purchases/orders/{$order->id}/issue", ['signature' => json_encode(['typed' => $this->finance->name])])->assertSessionHasNoErrors();

        return $order->refresh();
    }

    private function receive(PurchaseOrder $order, array $lines, ?User $by = null)
    {
        return $this->actingAs($by ?? $this->staff)->post("/office/purchases/orders/{$order->id}/receive", ['received_on' => today()->toDateString(), 'lines' => $lines]);
    }

    private function bill(PurchaseOrder $order, array $items, array $more = []): Bill
    {
        $this->actingAs($this->finance)->post('/office/bills', ['purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id, 'supplier_reference' => uniqid(), 'category' => 'equipment', 'currency' => 'TZS', 'issued_on' => today()->toDateString(), 'due_on' => today()->addDays(14)->toDateString(), 'tax_percent' => 18, 'items' => $items, ...$more])->assertSessionHasNoErrors();

        return Bill::latest('id')->first();
    }

    public function test_from_request_to_order_delivery_and_a_matching_bill(): void
    {
        $p = $this->approved();
        [$chair, $table] = $p->items->pluck('id')->all();
        $this->assertSame(['PR-'.now()->year.'-0001', 'approved', 900000], [$p->number, $p->status, $p->committed]);

        // Within the approved request, so there is no second approval.
        $o = $this->order($p, [$chair => [10, '48,000'], $table => [2, '200,000']]);
        $this->assertSame(['approved', 'PO-'.now()->year.'-0001', 880000, 158400, 1038400], [$o->status, $o->number, $o->net(), $o->tax, $o->total]);
        $this->assertSame(['ordered', 0], [$p->refresh()->status, $p->committed]);
        $this->receive($o, [$o->items[0]->id => ['accepted' => 1]])->assertStatus(422); // not sent yet
    }

    public function test_an_order_is_signed_received_in_parts_and_billed_for_what_came(): void
    {
        $p = $this->approved();
        [$chair, $table] = $p->items->pluck('id')->all();
        $stock = StockItem::create(['name' => 'Chairs', 'unit' => 'piece']);
        $body = $this->body($p, [$chair => [10, '48,000'], $table => [2, '200,000']]);
        $body['items'][0]['stock_item_id'] = $stock->id;
        $this->actingAs($this->finance)->post('/office/purchases/orders', $body)->assertSessionHasNoErrors();
        $o = PurchaseOrder::sole();
        $this->post("/office/purchases/orders/{$o->id}/issue", [])->assertSessionHasErrors('signature');
        $this->receive($o, [$o->items[0]->id => ['accepted' => 1]])->assertStatus(422);
        $o = $this->sign($o);
        $signature = Signature::where('purpose', 'issued')->sole();
        $this->assertSame(['sent', true, true], [$o->status, $signature->genuine(), $signature->unchanged()]);
        $this->assertStringStartsWith('%PDF', $this->get("/office/purchases/orders/{$o->id}/pdf")->assertOk()->getContent());
        [$a, $b] = $o->items->pluck('id')->all();

        // Too many, broken ones without a reason, and nothing at all.
        $this->receive($o, [$a => ['accepted' => 11]])->assertSessionHasErrors("lines.{$a}.accepted");
        $this->receive($o, [$a => ['accepted' => 5, 'rejected' => 1]])->assertSessionHasErrors("lines.{$a}.reason");
        $this->receive($o, [$a => ['accepted' => 0]])->assertSessionHasErrors('lines');
        $this->receive($o, [$a => ['accepted' => 1]], $this->person())->assertForbidden();
        $this->receive($o, [$a => ['accepted' => 6, 'rejected' => 2, 'reason' => 'Broken']])->assertSessionHasNoErrors();
        $grn = GoodsReceipt::sole();
        $this->assertSame(['partly_received', 6, 'ordered'], [$o->refresh()->status, $stock->refresh()->quantity, $p->refresh()->status]);
        $this->assertStringStartsWith('%PDF', $this->get("/office/purchases/receipts/{$grn->id}/pdf")->assertOk()->getContent());

        // Finance bills what came. More than that, or dearer, waits for approval.
        $this->actingAs($this->finance)->get("/office/bills/create?order={$o->id}")->assertInertia(fn ($page) => $page->count('from.items', 1)->where('from.items.0.quantity', 6)->where('from.due_on', today()->addDays(14)->toDateString()));
        $line = fn (int $n, string $price = '48,000') => [['purchase_order_item_id' => $a, 'description' => 'Chair', 'quantity' => $n, 'unit_price' => $price]];
        $this->assertSame('approved', ($first = $this->bill($o, $line(4)))->status);
        $much = $this->bill($o, $line(3));
        $this->assertSame(['pending', ['Chair: 7 billed, 6 accepted.']], [$much->status, app(OrderService::class)->differences($much)]);
        $this->get("/office/bills/{$much->id}")->assertInertia(fn ($page) => $page->count('bill.differences', 1));
        $this->post("/office/bills/{$much->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('pending', ($dear = $this->bill($o, $line(1, '49,000')))->status);
        $this->post("/office/bills/{$dear->id}/cancel");
        $this->assertSame('pending', ($extra = $this->bill($o, [['description' => 'Transport', 'quantity' => 1, 'unit_price' => '1']]))->status);
        $this->post("/office/bills/{$extra->id}/cancel");
        $this->assertSame('approved', $this->bill($o, $line(2))->status);
        $this->assertSame([$p->id, 0], [$first->purchase_request_id, app(FinanceReport::class)->receivedWithoutBill()]);

        // Billed goods cannot be undone, and the rest completes the order.
        $this->post("/office/purchases/receipts/{$grn->id}/undo")->assertSessionHasErrors('receipt');
        $this->receive($o, [$a => ['accepted' => 4], $b => ['accepted' => 2]])->assertSessionHasNoErrors();
        $this->assertSame(['received', today()->toDateString(), 'received', 10], [$o->refresh()->status, $o->completed_on->toDateString(), $p->refresh()->status, $stock->refresh()->quantity]);
        $second = GoodsReceipt::latest('id')->first();
        $this->post("/office/purchases/receipts/{$second->id}/undo")->assertSessionHasNoErrors();
        $this->assertSame(['partly_received', null, 'ordered', 6], [$o->refresh()->status, $o->completed_on, $p->refresh()->status, $stock->refresh()->quantity]);
        $this->post("/office/purchases/receipts/{$second->id}/undo")->assertStatus(422);

        // The rest never comes. Only what was accepted counts, and it can be ordered again.
        $this->actingAs($this->finance)->post("/office/purchases/orders/{$o->id}/close", ['reason' => 'Out of stock'])->assertSessionHasNoErrors();
        $this->assertSame(['closed', (int) (6 * 48000 * 1.18), 600000], [$o->refresh()->status, $o->committed, $p->refresh()->committed]);
        $this->get("/office/purchases/orders/create?request={$p->id}")->assertInertia(fn ($page) => $page->count('from.items', 2)->where('from.items.0.quantity', 4));
        $score = app(OrderService::class)->scores()->sole();
        $this->assertSame([1, 0, 25.0], [$score['orders'], $score['on_time'], $score['rejected']]);
        $this->post("/office/purchases/{$p->id}/finish")->assertSessionHasNoErrors();
        $this->assertSame(['received', 0], [$p->refresh()->status, $p->committed]);
    }

    public function test_an_order_outside_the_request_needs_approval(): void
    {
        $p = $this->approved();
        [$chair, $table] = $p->items->pluck('id')->all();
        $this->assertSame('pending', ($dear = $this->order($p, [$chair => [10, '60,000'], $table => [2, '200,000']]))->status);
        $this->post("/office/purchases/orders/{$dear->id}/decide", ['approve' => true])->assertSessionHasErrors('decision');
        $this->actingAs($this->manager)->post("/office/purchases/orders/{$dear->id}/decide", ['approve' => false, 'comment' => 'Too dear'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'approved'], [$dear->refresh()->status, $p->refresh()->status]);

        // Changed to fit the request, it is confirmed at once. A second one for the same items is too much.
        $this->actingAs($this->finance)->put("/office/purchases/orders/{$dear->id}", $this->body($p, [$chair => [10, '50,000']]))->assertSessionHasNoErrors();
        $this->assertSame('approved', $dear->refresh()->status);
        $this->assertSame(400000, $p->refresh()->committed);
        $this->assertSame('pending', ($again = $this->order($p, [$chair => [1, '1,000']]))->status);
        $this->post("/office/purchases/orders/{$again->id}/withdraw")->assertSessionHasNoErrors();
        $this->delete("/office/purchases/orders/{$again->id}")->assertSessionHasNoErrors();

        // Without a request there is always an approval.
        $free = $this->order($p, [$table => [1, '5,000']], ['purchase_request_id' => null, 'items' => [['description' => 'Cable', 'quantity' => 1, 'unit_price' => '5,000']]]);
        $this->assertSame('pending', $free->status);
        $this->actingAs($this->manager)->post("/office/approvals/order/{$free->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertSame('approved', $free->refresh()->status);
        $this->actingAs($this->staff)->get("/office/purchases/orders/{$free->id}")->assertForbidden();
        $this->get("/office/purchases/orders/{$dear->id}")->assertOk();
        $this->post('/office/purchases/orders', [])->assertForbidden();
    }

    public function test_offers_are_compared_and_the_dearer_one_needs_a_reason_and_approval(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $p = $this->approved();
        [$chair, $table] = $p->items->pluck('id')->all();
        $url = "/office/purchases/{$p->id}";
        $this->actingAs($this->staff)->post("{$url}/quotes", [])->assertForbidden();
        $this->actingAs($this->finance)->post("{$url}/ask", ['suppliers' => [$this->shop->id, $this->other->id], 'answer_by' => today()->addWeek()->toDateString(), 'email' => true])->assertSessionHasNoErrors();
        Mail::assertSent(CandidateMail::class, 2);
        $letter = $p->quotes()->first();
        $this->assertStringStartsWith('%PDF', $this->get("{$url}/quotes/{$letter->id}/pdf")->assertOk()->getContent());
        $quote = fn (Supplier $s, $chairs, $tables) => $this->post("{$url}/quotes", ['supplier_id' => $s->id, 'quoted_on' => today()->toDateString(), 'delivery_days' => 3, 'prices' => [$chair => $chairs, $table => $tables], 'file' => UploadedFile::fake()->create('offer.pdf', 5)])->assertSessionHasNoErrors();
        $quote($this->shop, '50,000', '190,000');
        $quote($this->other, '45,000', '190,000');
        $this->assertSame(2, $p->quotes()->count());
        $this->get($url)->assertInertia(fn ($page) => $page->where('quotes.0.total', 880000)->where('quotes.1.total', 830000)->where('quotes.1.complete', true));
        $this->get("/office/purchases/orders/create?request={$p->id}&supplier={$this->other->id}")->assertInertia(fn ($page) => $page->where('from.items.0.unit_price', 45000)->where('from.expected_on', today()->addDays(3)->toDateString()));

        // The dearer one: the draft is kept, and a reason is asked for.
        $lines = [$chair => [10, '50,000'], $table => [2, '190,000']];
        $this->post('/office/purchases/orders', $this->body($p, $lines))->assertSessionHasErrors('reason');
        $draft = PurchaseOrder::sole();
        $this->assertSame('draft', $draft->status);
        $this->put("/office/purchases/orders/{$draft->id}", $this->body($p, $lines, ['reason' => 'Better quality']))->assertSessionHasNoErrors();
        $this->assertSame('pending', $draft->refresh()->status);
        $this->actingAs($this->manager)->get("/office/approvals/order/{$draft->id}")->assertInertia(fn ($page) => $page->where('item.facts.Why this supplier', 'Better quality'));
        $this->actingAs($this->finance)->post("/office/purchases/orders/{$draft->id}/cancel", ['reason' => 'Changed our mind'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->order($p, [$chair => [10, '45,000']], ['supplier_id' => $this->other->id])->status);

        // The rules can ask for more offers.
        $this->actingAs($this->manager)->put('/office/purchases/rules', ['quotes' => 3])->assertForbidden();
        $this->actingAs($this->finance)->put('/office/purchases/rules', ['quotes' => 3, 'quotes_from' => '500,000', 'order_terms' => 'Ours'])->assertSessionHasNoErrors();
        $this->assertSame('500000', Setting::purchasing()['quotes_from']);
        $this->assertSame('pending', $this->order($p, [$table => [2, '190,000']])->status);

        // The offers stay with the items when the request changes, and a blocked supplier gets nothing new.
        $this->post("/office/suppliers/{$this->shop->id}/block", ['reason' => 'Late every time'])->assertSessionHasNoErrors();
        $this->post("{$url}/quotes", ['supplier_id' => $this->shop->id, 'quoted_on' => today()->toDateString(), 'prices' => [$chair => 1]])->assertSessionHasErrors('supplier_id');
        $this->post('/office/purchases/orders', $this->body($p, $lines))->assertSessionHasErrors('supplier_id');
    }

    public function test_changing_a_waiting_request_keeps_the_prices_of_its_items(): void
    {
        $body = ['title' => 'Paper', 'currency' => 'TZS', 'items' => [['description' => 'A4', 'quantity' => 5, 'unit_price' => '10,000'], ['description' => 'A3', 'quantity' => 1, 'unit_price' => '20,000']]];
        $this->actingAs($this->staff)->post('/office/purchases', $body);
        $p = PurchaseRequest::sole();
        [$a4, $a3] = $p->items->pluck('id')->all();
        $this->actingAs($this->finance)->post("/office/purchases/{$p->id}/quotes", ['supplier_id' => $this->shop->id, 'quoted_on' => today()->toDateString(), 'prices' => [$a4 => '9,000', $a3 => '18,000']])->assertSessionHasNoErrors();
        $body['items'] = [['description' => 'Pens', 'quantity' => 3, 'unit_price' => '500'], ['description' => 'A4', 'quantity' => 8, 'unit_price' => '10,000']];
        $this->actingAs($this->staff)->put("/office/purchases/{$p->id}", $body)->assertSessionHasNoErrors();
        $this->assertSame([$a4], $p->quotes()->sole()->items->pluck('purchase_item_id')->all());
        $this->get("/office/purchases/{$p->id}")->assertInertia(fn ($page) => $page->where('quotes.0.total', 72000)->where('quotes.0.complete', false));
        $this->actingAs($this->person())->get("/office/purchases/{$p->id}")->assertForbidden();
    }

    public function test_a_sent_order_is_revised_or_cancelled_while_nothing_came(): void
    {
        $p = $this->approved();
        $chair = $p->items[0]->id;
        $o = $this->sign($this->order($p, [$chair => [10, '50,000']]));
        $this->put("/office/purchases/orders/{$o->id}", $this->body($p, [$chair => [5, '50,000']]))->assertStatus(422);
        $this->post("/office/purchases/orders/{$o->id}/revise")->assertRedirect("/office/purchases/orders/{$o->id}/edit");
        $this->put("/office/purchases/orders/{$o->id}", $this->body($p, [$chair => [5, '50,000']]))->assertSessionHasNoErrors();
        $this->assertSame([1, 'approved'], [$o->refresh()->revision, $o->status]);
        // The old signature was for the old order.
        $this->assertFalse(Signature::where('purpose', 'issued')->sole()->unchanged());
        $this->sign($o);
        $this->receive($o, [$o->items()->first()->id => ['accepted' => 1]])->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post("/office/purchases/orders/{$o->id}/revise")->assertStatus(422);
        $this->post("/office/purchases/orders/{$o->id}/cancel", ['reason' => 'x'])->assertStatus(422);
        $this->post("/office/purchases/{$p->id}/cancel")->assertStatus(422);
        $second = $this->sign($this->order($p, [$p->items[1]->id => [2, '200,000']]));
        $this->post("/office/purchases/orders/{$second->id}/cancel", ['reason' => 'Not needed'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $second->refresh()->status);
        $this->assertStringStartsWith('%PDF', $this->get("/office/purchases/orders/{$second->id}/pdf")->assertOk()->getContent());
    }

    public function test_the_same_person_cannot_count_the_goods_and_pass_the_bill(): void
    {
        $p = $this->approved();
        $o = $this->sign($this->order($p, [$p->items[0]->id => [10, '50,000']]));
        $id = $o->items()->first()->id;
        $this->receive($o, [$id => ['accepted' => 10]], $this->finance)->assertSessionHasNoErrors();
        $items = [['purchase_order_item_id' => $id, 'description' => 'Chair', 'quantity' => 10, 'unit_price' => '50,000']];
        $this->assertSame('pending', $this->bill($o, $items)->status);
        $this->post('/office/bills', ['purchase_order_id' => $o->id, 'supplier_id' => $this->other->id, 'category' => 'equipment', 'currency' => 'TZS', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'tax_percent' => 0, 'items' => $items])->assertSessionHasErrors('supplier_id');
        $this->post('/office/bills', ['purchase_request_id' => $p->id, 'supplier_id' => $this->shop->id, 'category' => 'equipment', 'currency' => 'TZS', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'tax_percent' => 0, 'items' => [['description' => 'Chair', 'quantity' => 1, 'unit_price' => '1']]])->assertSessionHasErrors('purchase_order_id');
    }

    public function test_budget_report_and_reminders_follow_the_orders(): void
    {
        $p = $this->approved();
        $o = $this->sign($this->order($p, [$p->items[0]->id => [10, '40,000']], ['tax_percent' => 0]));
        // 400,000 ordered, and two tables of 200,000 still to order.
        $this->actingAs($this->finance)->get('/office/budgets')->assertInertia(fn ($page) => $page->where('rows.0.purchases', 800000));
        $o->update(['expected_on' => today()->subDay()]);
        $this->artisan('office:remind', ['what' => 'daily']);
        $this->assertTrue($this->staff->notifications()->get()->contains(fn ($n) => $n->data['title'] === 'A delivery is late'));
        $this->get('/office/purchases/report')->assertInertia(fn ($page) => $page->where('totals.ordered', 400000)->where('totals.late', 1)->where('suppliers.0.on_time', 0));
        $this->assertStringContainsString($o->number, $this->get('/office/purchases/report/export')->assertOk()->streamedContent());
        $this->get('/office/purchases/orders?status=late')->assertInertia(fn ($page) => $page->count('orders.data', 1));
        $this->get("/office/suppliers/{$this->shop->id}")->assertInertia(fn ($page) => $page->count('orders', 1));
    }
}
