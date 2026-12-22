<?php

namespace Tests\Feature;

use App\Mail\InvoiceMail;
use App\Mail\StatementMail;
use App\Models\Account;
use App\Models\AccountEntry;
use App\Models\Bill;
use App\Models\Client;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Loan;
use App\Models\PurchaseRequest;
use App\Models\RecurringInvoice;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FinanceReport;
use App\Support\Repeats;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 10:00:00');
        $this->today = today()->toDateString();
        $this->finance = $this->person('Finance');
        $this->actingAs($this->finance);
    }

    private function account(array $data = []): Account
    {
        $name = $data['name'] ?? 'CRDB';
        $this->post('/office/accounts', ['name' => $name, 'kind' => 'bank', 'currency' => 'TZS', 'opening_balance' => '1,000,000', 'opened_on' => '2026-01-01', ...$data])->assertSessionHasNoErrors();

        return Account::firstWhere('name', $name);
    }

    private function invoice(array $data = [], bool $sent = true): Invoice
    {
        $client = Client::firstOrCreate(['name' => 'Asha Ltd'], ['email' => 'asha@example.com']);
        $this->post('/office/invoices', ['client_id' => $client->id, 'issued_on' => $this->today, 'due_on' => today()->addDays(30)->toDateString(), 'currency' => 'TZS', 'tax_percent' => 18, 'items' => [['description' => 'Work', 'quantity' => 1, 'unit_price' => '1000000']], ...$data])->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->first();

        if ($sent) {
            $this->post("/office/invoices/{$invoice->id}/status", ['status' => 'sent'])->assertSessionHasNoErrors();
        }

        return $invoice->fresh();
    }

    private function billData(array $data = []): array
    {
        $supplier = Supplier::firstOrCreate(['name' => 'Landlord']);

        return ['supplier_id' => $supplier->id, 'supplier_reference' => 'L-1', 'category' => 'rent', 'issued_on' => $this->today, 'due_on' => today()->addDays(10)->toDateString(), 'currency' => 'TZS', 'tax_percent' => 0, 'items' => [['description' => 'Office rent', 'quantity' => 1, 'unit_price' => '800000']], ...$data];
    }

    private function bill(array $data = [], bool $approved = true): Bill
    {
        $this->post('/office/bills', $this->billData($data))->assertSessionHasNoErrors();
        $bill = Bill::latest('id')->first();

        if ($approved) {
            $this->actingAs($this->person('Manager'))->post("/office/bills/{$bill->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
            $this->actingAs($this->finance);
        }

        return $bill->fresh();
    }

    public function test_accounts_keep_entries_transfers_and_a_running_balance(): void
    {
        $bank = $this->account();
        $cash = $this->account(['name' => 'Petty cash', 'kind' => 'cash', 'opening_balance' => '0']);
        $dollars = $this->account(['name' => 'USD account', 'currency' => 'USD', 'opening_balance' => '10.50']);
        $this->assertSame(1050, $dollars->balance());
        $entry = fn (Account $a, array $data) => $this->post("/office/accounts/{$a->id}/entries", ['direction' => 'out', 'amount' => '5000', 'happened_on' => $this->today, 'category' => 'bank_charges', 'description' => 'June fees', ...$data]);
        $entry($bank, [])->assertSessionHasNoErrors();
        $entry($bank, ['category' => 'capital'])->assertSessionHasErrors('category');
        $entry($bank, ['happened_on' => '2025-12-31'])->assertSessionHasErrors('happened_on');
        $entry($cash, [])->assertSessionHasErrors('account_id'); // An empty cash box gives nothing.
        $this->assertSame(995000, $bank->balance());

        $move = ['from_id' => $bank->id, 'to_id' => $cash->id, 'amount' => '100000', 'happened_on' => $this->today];
        $this->post('/office/accounts/transfer', [...$move, 'to_id' => $bank->id])->assertSessionHasErrors('to_id');
        $this->post('/office/accounts/transfer', $move)->assertSessionHasNoErrors();
        $this->post('/office/accounts/transfer', [...$move, 'to_id' => $dollars->id])->assertSessionHasErrors('received');
        $this->post('/office/accounts/transfer', [...$move, 'to_id' => $dollars->id, 'received' => '38.50'])->assertSessionHasNoErrors();
        $this->assertSame([795000, 100000, 4900], [$bank->balance(), $cash->balance(), $dollars->balance()]);

        $this->get("/office/accounts/{$bank->id}")->assertInertia(fn ($p) => $p->component('office/finance/account')->where('opening', 1000000)->count('entries', 3)->where('entries.2.balance', 795000));
        $this->assertStringContainsString('"June fees","Bank Charges",,,5000,995000', $this->get("/office/accounts/{$bank->id}/export")->streamedContent());

        // Checked entries are fixed until the check comes off.
        $fees = AccountEntry::where('category', 'bank_charges')->sole();
        $this->post("/office/accounts/{$bank->id}/check", ['entry_ids' => [$fees->id], 'checked' => true])->assertSessionHasNoErrors();
        $this->delete("/office/account-entries/{$fees->id}")->assertSessionHasErrors('payment');
        $this->post("/office/accounts/{$bank->id}/check", ['entry_ids' => [$fees->id], 'checked' => false]);
        $this->put("/office/account-entries/{$fees->id}", ['direction' => 'out', 'amount' => '7000', 'happened_on' => $this->today, 'category' => 'bank_charges', 'description' => 'Fees'])->assertSessionHasNoErrors();
        $this->assertSame(793000, $bank->balance());
        $this->delete('/office/account-entries/'.AccountEntry::where('account_id', $cash->id)->value('id'))->assertSessionHasNoErrors();
        $this->assertSame([893000, 0], [$bank->balance(), $cash->balance()]);

        $this->delete("/office/accounts/{$bank->id}")->assertStatus(422);
        $this->delete("/office/accounts/{$cash->id}")->assertSessionHasNoErrors();
        $this->put("/office/accounts/{$bank->id}", ['name' => 'CRDB', 'kind' => 'bank', 'currency' => 'USD', 'opened_on' => '2026-01-01', 'opening_balance' => '1000000'])->assertSessionHasErrors('currency');
        $this->actingAs($this->person('Director'))->get("/office/accounts/{$bank->id}")->assertOk();
        $this->post("/office/accounts/{$bank->id}/entries", [])->assertForbidden();
    }

    public function test_invoice_payments_reach_the_account_with_withholding_tax_and_receipt(): void
    {
        $invoice = $this->invoice();
        $bank = $this->account();
        $dollars = $this->account(['name' => 'USD', 'currency' => 'USD', 'opening_balance' => '0']);
        $pay = fn (array $data) => $this->post("/office/invoices/{$invoice->id}/payments", ['paid_on' => $this->today, 'method' => 'bank', 'amount' => '500000', ...$data]);
        $pay([])->assertSessionHasErrors('account_id');
        $pay(['account_id' => $bank->id, 'withheld' => '500001'])->assertSessionHasErrors('withheld');
        $pay(['account_id' => $dollars->id])->assertSessionHasErrors('account_amount');
        $pay(['account_id' => $bank->id, 'withheld' => '50000'])->assertSessionHasNoErrors();
        $this->assertSame([1450000, 680000], [$bank->balance(), $invoice->fresh()->balance()]);
        $pay(['account_id' => $dollars->id, 'account_amount' => '270', 'amount' => '680000'])->assertSessionHasNoErrors();
        $this->assertSame([27000, 'paid'], [$dollars->balance(), $invoice->fresh()->displayStatus()]);

        $payment = $invoice->payments()->first();
        $this->get("/office/invoices/{$invoice->id}/payments/{$payment->id}/receipt")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/office/invoices/{$invoice->id}")->assertInertia(fn ($p) => $p->where('invoice.payments.0.entry.account.name', 'CRDB'));

        // The entry moves with its payment and cannot be removed by itself.
        $this->delete("/office/account-entries/{$payment->entry->id}")->assertStatus(422);
        $second = $this->account(['name' => 'NMB', 'opening_balance' => '0']);
        $this->put("/office/account-entries/{$payment->entry->id}", ['account_id' => $second->id])->assertSessionHasNoErrors();
        $this->put("/office/account-entries/{$payment->entry->id}", ['account_id' => $dollars->id])->assertSessionHasErrors('account_id');
        $this->assertSame([1000000, 450000], [$bank->balance(), $second->balance()]);
        $this->delete("/office/invoices/{$invoice->id}/payments/{$payment->id}")->assertSessionHasNoErrors();
        $this->assertSame([0, 500000], [$second->balance(), $invoice->fresh()->balance()]);
        $this->assertSame(1, AccountEntry::count());
    }

    public function test_credit_notes_lower_an_invoice_and_can_be_refunded(): void
    {
        $bank = $this->account();
        $invoice = $this->invoice();
        $note = fn (string $amount) => $this->post("/office/invoices/{$invoice->id}/credit-notes", ['amount' => $amount, 'issued_on' => $this->today, 'reason' => 'Part was not done']);
        $note('1180001')->assertSessionHasErrors('amount');
        $note('118000')->assertSessionHasNoErrors();
        $first = CreditNote::sole();
        $this->assertSame(['CN-2026-0001', 18000], [$first->number, $first->tax]);
        $this->assertSame(1062000, $invoice->fresh()->balance());
        $this->post("/office/invoices/{$invoice->id}/status", ['status' => 'cancelled'])->assertStatus(422);
        $this->post("/office/invoices/{$invoice->id}/payments", ['paid_on' => $this->today, 'method' => 'bank', 'amount' => '1062000', 'account_id' => $bank->id])->assertSessionHasNoErrors();

        // The rest is credited after it was paid, so the client gets the money back.
        $note('1062000')->assertSessionHasNoErrors();
        $second = CreditNote::latest('id')->first();
        $this->assertSame([162000, -1062000, 'credited'], [$second->tax, $invoice->fresh()->balance(), $invoice->fresh()->displayStatus()]);
        $refund = fn (string $amount) => $this->post("/office/credit-notes/{$second->id}/refund", ['amount' => $amount, 'refunded_on' => $this->today, 'account_id' => $bank->id]);
        $refund('1062001')->assertSessionHasErrors('amount');
        $refund('1062000')->assertSessionHasNoErrors();
        $this->assertSame([0, 1000000], [$invoice->fresh()->balance(), $bank->balance()]);
        $this->post("/office/credit-notes/{$second->id}/cancel")->assertStatus(422);
        $this->delete("/office/credit-notes/{$second->id}/refund")->assertSessionHasNoErrors();
        $this->post("/office/credit-notes/{$second->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame([0, 2062000], [$invoice->fresh()->balance(), $bank->balance()]);
        $this->get("/office/credit-notes/{$second->id}/pdf")->assertOk();
        $this->get("/office/invoices/{$invoice->id}/pdf")->assertOk();
        $this->get("/office/invoices/{$invoice->id}")->assertInertia(fn ($p) => $p->count('invoice.credit_notes', 2));
    }

    public function test_bills_need_approval_by_somebody_else_before_payment(): void
    {
        Storage::fake('local');
        $cash = $this->account(['name' => 'Cash', 'kind' => 'cash', 'opening_balance' => '500000']);
        $bank = $this->account();
        $bill = $this->bill(['file' => UploadedFile::fake()->create('rent.pdf', 5), 'department_id' => null], approved: false);
        $this->assertSame(['BILL-2026-0001', 'pending', 800000], [$bill->number, $bill->status, $bill->total]);
        $this->post('/office/bills', $this->billData())->assertSessionHasErrors('supplier_reference'); // the same invoice twice
        $this->post("/office/bills/{$bill->id}/decide", ['approve' => true])->assertSessionHasErrors('decision');
        $pay = fn (array $data = []) => $this->post("/office/bills/{$bill->id}/payments", ['amount' => '800000', 'paid_on' => $this->today, 'method' => 'bank', 'account_id' => $bank->id, ...$data]);
        $pay()->assertSessionHasErrors('amount');

        $manager = $this->person('Manager');
        $this->actingAs($manager)->get("/office/bills/{$bill->id}")->assertOk();
        $this->get('/office/attachments/'.$bill->attachments()->value('id'))->assertOk();
        $this->post("/office/bills/{$bill->id}/decide", ['approve' => false, 'comment' => 'Wrong month'])->assertSessionHasNoErrors();
        $this->post("/office/bills/{$bill->id}/payments", [])->assertForbidden();
        $this->actingAs($this->finance)->post("/office/bills/{$bill->id}", [...$this->billData(['supplier_reference' => 'L-2']), '_method' => 'put'])->assertSessionHasNoErrors();
        $this->assertSame('pending', $bill->fresh()->status);
        $this->actingAs($manager)->post("/office/bills/{$bill->id}/decide", ['approve' => true])->assertSessionHasNoErrors();

        $this->actingAs($this->finance)->put("/office/bills/{$bill->id}", $this->billData())->assertForbidden();
        $pay(['account_id' => $cash->id])->assertSessionHasErrors('account_id'); // more than the cash box holds
        $pay(['withheld' => '80000'])->assertSessionHasNoErrors();
        $this->assertSame([280000, 'paid'], [$bank->balance(), $bill->fresh()->displayStatus()]);
        $pay(['amount' => '1'])->assertSessionHasErrors('amount');
        $this->post("/office/bills/{$bill->id}/cancel")->assertStatus(422);
        $this->delete("/office/bills/{$bill->id}/payments/{$bill->payments()->value('id')}")->assertSessionHasNoErrors();
        $this->assertSame(1000000, $bank->balance());

        foreach (['pending' => 0, 'to_pay' => 1, 'overdue' => 0, 'paid' => 0] as $status => $count) {
            $this->get("/office/bills?status={$status}")->assertInertia(fn ($p) => $p->count('bills.data', $count));
        }

        $this->get("/office/suppliers/{$bill->supplier_id}")->assertInertia(fn ($p) => $p->where('owed.0.amount', 800000));
        $this->delete("/office/suppliers/{$bill->supplier_id}")->assertSessionHasErrors('supplier');
        $this->delete("/office/bills/{$bill->id}")->assertStatus(422);
        $this->post("/office/bills/{$bill->id}/cancel")->assertSessionHasNoErrors();
        $this->actingAs($this->person())->get("/office/bills/{$bill->id}")->assertForbidden();
    }

    public function test_a_bill_within_an_approved_purchase_needs_no_second_approval(): void
    {
        $supplier = Supplier::create(['name' => 'Shop']);
        $purchase = PurchaseRequest::create(['user_id' => $this->person()->id, 'supplier_id' => $supplier->id, 'title' => 'Chairs', 'currency' => 'TZS', 'total' => 300000, 'status' => 'received']);
        $purchase->items()->create(['description' => 'Chair', 'quantity' => 3, 'unit_price' => 100000]);
        $this->get("/office/bills/create?purchase={$purchase->id}")->assertInertia(fn ($p) => $p->where('from.supplier_id', $supplier->id)->count('from.items', 1));
        $line = fn (int $n) => ['purchase_request_id' => $purchase->id, 'category' => 'equipment', 'supplier_reference' => "S-{$n}", 'tax_percent' => 18, 'items' => [['description' => 'Chair', 'quantity' => $n, 'unit_price' => '100000']]];
        $this->assertSame('approved', $this->bill($line(2), approved: false)->status);
        $this->assertSame('pending', $this->bill($line(3), approved: false)->status); // together more than the purchase
        $this->get('/office/purchases')->assertInertia(fn ($p) => $p->count('purchases.data.0.bills', 2));
        $this->assertSame(0, app(FinanceReport::class)->receivedWithoutBill());
    }

    public function test_claims_loans_and_undo_move_money(): void
    {
        $bank = $this->account();
        $claim = Expense::create(['user_id' => $this->person()->id, 'description' => 'Taxi', 'category' => 'transport', 'currency' => 'TZS', 'amount' => 20000, 'spent_on' => $this->today, 'status' => 'approved']);
        $this->post("/office/expenses/{$claim->id}/pay")->assertSessionHasErrors('account_id');
        $this->assertSame('approved', $claim->fresh()->status);
        $this->post("/office/expenses/{$claim->id}/pay", ['account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->assertSame(980000, $bank->balance());
        $this->post("/office/expenses/{$claim->id}/unpay")->assertSessionHasNoErrors();
        $this->assertSame([1000000, 'approved'], [$bank->balance(), $claim->fresh()->status]);

        $loan = Loan::create(['user_id' => $claim->user_id, 'kind' => 'loan', 'amount' => 300000, 'installment' => 100000, 'starts_on' => '2026-07-01', 'reason' => 'School fees', 'status' => 'approved']);
        $this->post("/office/loans/{$loan->id}/pay-out", ['paid_out_on' => $this->today, 'account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->post("/office/loans/{$loan->id}/repayments", ['amount' => '50000', 'paid_on' => $this->today, 'account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->assertSame(750000, $bank->balance());
        $this->delete("/office/loans/{$loan->id}/repayments/{$loan->repayments()->value('id')}")->assertSessionHasNoErrors();
        $this->assertSame(700000, $bank->balance());
    }

    public function test_closed_books_refuse_changes(): void
    {
        $bank = $this->account();
        $invoice = $this->invoice(['issued_on' => '2026-05-10']);
        $draft = $this->invoice(['issued_on' => '2026-05-11'], sent: false);
        $this->post("/office/invoices/{$invoice->id}/payments", ['paid_on' => '2026-05-20', 'method' => 'bank', 'amount' => '1000', 'account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->put('/office/finance/close', ['until' => $this->today])->assertSessionHasErrors('until');
        $this->put('/office/finance/close', ['until' => '2026-05-31'])->assertSessionHasNoErrors();

        $this->post("/office/invoices/{$invoice->id}/payments", ['paid_on' => '2026-05-31', 'method' => 'bank', 'amount' => '1000', 'account_id' => $bank->id])->assertSessionHasErrors('paid_on');
        $this->delete("/office/invoices/{$invoice->id}/payments/{$invoice->payments()->value('id')}")->assertSessionHasErrors('payment');
        $this->post("/office/invoices/{$draft->id}/status", ['status' => 'sent'])->assertSessionHasErrors('status');
        $this->post('/office/bills', $this->billData(['issued_on' => '2026-05-30']))->assertSessionHasErrors('issued_on');
        $this->post("/office/accounts/{$bank->id}/entries", ['direction' => 'out', 'amount' => '1', 'happened_on' => '2026-05-30', 'category' => 'bank_charges', 'description' => 'x'])->assertSessionHasErrors('happened_on');
        $this->delete('/office/account-entries/'.AccountEntry::value('id'))->assertStatus(422);
        $this->post("/office/invoices/{$invoice->id}/credit-notes", ['amount' => '1000', 'issued_on' => $this->today, 'reason' => 'June correction'])->assertSessionHasNoErrors();
        $this->put('/office/finance/close', ['until' => null])->assertSessionHasNoErrors();
        $this->post("/office/invoices/{$draft->id}/status", ['status' => 'sent'])->assertSessionHasNoErrors();
        $this->actingAs($this->person('Director'))->put('/office/finance/close', ['until' => '2026-05-31'])->assertForbidden();
    }

    public function test_recurring_invoices_and_bills_come_back_by_themselves(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $client = Client::create(['name' => 'Hosted', 'email' => 'h@example.com']);
        $body = ['client_id' => $client->id, 'title' => 'Hosting', 'repeats' => 'monthly', 'next_on' => '2026-07-31', 'ends_on' => '2026-10-01', 'due_days' => 14, 'email' => true, 'currency' => 'TZS', 'tax_percent' => 18, 'items' => [['description' => 'Hosting', 'quantity' => 1, 'unit_price' => '100000']]];
        $this->post('/office/recurring-invoices', [...$body, 'next_on' => '2026-06-01'])->assertSessionHasErrors('next_on');
        $this->post('/office/recurring-invoices', $body)->assertSessionHasNoErrors();
        $plan = RecurringInvoice::sole();
        $this->get('/office/recurring-invoices')->assertOk();
        $this->get("/office/recurring-invoices/{$plan->id}/edit")->assertOk();
        $rent = $this->bill(['repeats' => 'monthly', 'issued_on' => '2026-05-31', 'due_on' => '2026-06-05']);
        $this->assertSame('2026-06-30', $rent->next_on->toDateString());

        $this->artisan('office:repeat')->assertSuccessful();
        $this->assertSame([0, 1], [Invoice::count(), Bill::count()]);

        // The server was off for a while: the missed months follow, then the plan ends.
        $this->travelTo('2026-10-05 06:00:00');
        $this->artisan('office:repeat')->assertSuccessful();
        $this->artisan('office:repeat')->assertSuccessful();
        $this->assertSame(['2026-07-31', '2026-08-31', '2026-09-30'], Invoice::orderBy('id')->get()->map(fn ($i) => $i->issued_on->toDateString())->all());
        $this->assertSame([118000, 'sent', '2026-08-14'], [Invoice::first()->total, Invoice::first()->status, Invoice::first()->due_on->toDateString()]);
        $this->assertFalse($plan->fresh()->active);
        Mail::assertSent(InvoiceMail::class, 3);

        $copy = Bill::latest('id')->first();
        $this->assertSame([2, 'pending', '2026-06-30', '2026-07-05', '2026-07-31', null], [Bill::count(), $copy->status, $copy->issued_on->toDateString(), $copy->due_on->toDateString(), $copy->next_on->toDateString(), $copy->supplier_reference]);
        $this->assertNull($rent->fresh()->repeats);
        $this->post("/office/bills/{$copy->id}/repeat", ['repeats' => null])->assertSessionHasNoErrors();
        $this->assertNull($copy->fresh()->next_on);
        $this->post("/office/recurring-invoices/{$plan->id}/toggle")->assertStatus(422);
        $this->delete("/office/recurring-invoices/{$plan->id}")->assertSessionHasNoErrors();
        $this->assertSame(3, Invoice::count());
        $this->assertSame('2027-02-28', Repeats::after(CarbonImmutable::parse('2027-01-31'), 'monthly', 31)->toDateString());
    }

    public function test_reports_ageing_and_statement_add_up(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        Setting::put(['vrn' => '40-000000-A']);
        $bank = $this->account();
        $old = $this->invoice(['issued_on' => '2026-03-01', 'due_on' => '2026-04-01']);
        $this->invoice();
        $this->post("/office/invoices/{$old->id}/payments", ['paid_on' => '2026-05-01', 'method' => 'bank', 'amount' => '180000', 'withheld' => '50000', 'account_id' => $bank->id]);
        $this->post("/office/invoices/{$old->id}/credit-notes", ['amount' => '118000', 'issued_on' => '2026-05-02', 'reason' => 'Discount']);
        $this->bill(['tax_percent' => 18]);
        $this->bill(['supplier_reference' => 'L-9'], approved: false); // not approved, so it does not count
        Expense::create(['user_id' => $this->finance->id, 'description' => 'Bus', 'category' => 'transport', 'currency' => 'TZS', 'amount' => 30000, 'spent_on' => '2026-05-05', 'status' => 'approved']);
        $this->post("/office/accounts/{$bank->id}/entries", ['direction' => 'out', 'amount' => '5000', 'happened_on' => $this->today, 'category' => 'bank_charges', 'description' => 'Fees']);
        $this->post("/office/accounts/{$bank->id}/entries", ['direction' => 'in', 'amount' => '900000', 'happened_on' => $this->today, 'category' => 'capital', 'description' => 'Owner']);

        $this->get('/office/finance-report?from=2026-01-01&to=2026-06-30')->assertInertia(function ($p) {
            $rows = collect($p->toArray()['props']['rows'])->pluck('amount', 'category')->all();
            ksort($rows);
            $this->assertSame(['bank_charges' => 5000, 'credit_notes' => -100000, 'rent' => 800000, 'sales' => 2000000, 'transport' => 30000], $rows);
            $p->where('taxes.vat_out', 342000)->where('taxes.vat_in', 144000)->where('taxes.withheld_by_clients', 50000)->count('months', 3);
        });
        $this->get('/office/finance-report?from=2027-01-01&to=2027-06-30')->assertInertia(fn ($p) => $p->where('rows.0.amount', 0)->where('rows.0.before', 2000000));
        $this->assertStringContainsString('Result,,TZS,1065000,0', $this->get('/office/finance-report/export?from=2026-01-01&to=2026-06-30')->streamedContent());

        // 882,000 is 75 days late, 1,180,000 is not due.
        $this->get('/office/ageing')->assertInertia(fn ($p) => $p->where('clients.0.d90', 882000)->where('clients.0.not_due', 1180000)->where('clients.0.total', 2062000)->where('suppliers.0.total', 944000));
        $this->assertStringContainsString('"Asha Ltd",TZS,1180000,0,0,882000,0,0,2062000', $this->get('/office/ageing/export?side=clients')->streamedContent());
        $this->get('/office/finance')->assertInertia(fn ($p) => $p->where('owedToUs', 2062000)->where('late', 882000)->where('weOwe', 944000)->where('accounts.0.balance', 2025000)->where('flow.11.in', 900000)->where('flow.10.in', 130000)->where('pending', 1));

        $statement = app(FinanceReport::class)->statement($old->client_id, CarbonImmutable::parse('2026-05-02'), CarbonImmutable::parse('2026-06-30'), 'TZS');
        $this->assertSame([1000000, 2, 2062000], [$statement['opening'], $statement['lines']->count(), $statement['closing']]);
        $this->assertSame([882000, 2062000], $statement['lines']->pluck('balance')->all());
        $this->get("/office/clients/{$old->client_id}/statement")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post("/office/clients/{$old->client_id}/statement", ['to_email' => 'asha@example.com', 'from' => '2026-01-01', 'to' => $this->today])->assertSessionHasNoErrors();
        Mail::assertSent(StatementMail::class, fn ($m) => $m->balance === 'TZS 2,062,000');

        foreach (['open' => 2, 'overdue' => 1, 'paid' => 0, 'draft' => 0] as $status => $count) {
            $this->get("/office/invoices?status={$status}&q=asha")->assertInertia(fn ($p) => $p->count('invoices.data', $count));
        }
    }
}
