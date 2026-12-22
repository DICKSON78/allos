<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Concerns\PricesLines;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\PriceItem;
use App\Models\Project;
use App\Models\Setting;
use App\Services\InvoiceService;
use App\Services\LedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    use PricesLines;

    public const METHODS = ['bank', 'mobile_money', 'cash', 'card', 'cheque'];

    private const FILTERS = ['draft', 'open', 'overdue', 'paid', 'cancelled'];

    public function __construct(private LedgerService $ledger, private InvoiceService $invoices) {}

    public function index(Request $request): Response
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(self::FILTERS)], 'q' => ['nullable', 'string', 'max:100']]);
        $status = $data['status'] ?? null;
        $left = 'total + (select coalesce(sum(refund), 0) - coalesce(sum(total), 0) from credit_notes where invoice_id = invoices.id and cancelled_at is null) - (select coalesce(sum(amount), 0) from payments where invoice_id = invoices.id)';
        $invoices = Invoice::with('client:id,name')->latest('id')->when($data['q'] ?? null, fn ($q, $text) => $q->where(fn ($q) => $q->where('number', 'like', "%{$text}%")->orWhereHas('client', fn ($q) => $q->where('name', 'like', "%{$text}%"))));

        match ($status) {
            null => null,
            'open' => $invoices->where('status', 'sent')->whereRaw("{$left} > 0"),
            'overdue' => $invoices->where('status', 'sent')->whereDate('due_on', '<', today())->whereRaw("{$left} > 0"),
            'paid' => $invoices->where('status', 'sent')->whereRaw("{$left} <= 0"),
            default => $invoices->where('status', $status),
        };

        return Inertia::render('office/invoices/index', [
            'invoices' => $invoices->paginate(30)->withQueryString()->through($this->summary(...)), 'status' => $status, 'q' => $data['q'] ?? '', 'filters' => self::FILTERS,
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(Invoice $invoice): Response
    {
        abort_unless($invoice->status === 'draft', 403, 'Only drafts can be edited.');

        return $this->form($invoice->load('items'));
    }

    public function show(Invoice $invoice): Response
    {
        $invoice->load('client', 'project:id,name', 'quotation:id,number', 'items', 'recurring:id,title', 'payments.recorder:id,name', 'payments.entry.account:id,name', 'creditNotes.creator:id,name', 'creditNotes.entry.account:id,name');

        return Inertia::render('office/invoices/show', ['invoice' => [...$invoice->toArray(), ...$this->summary($invoice)], 'accounts' => Account::choices()]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $items] = $this->validated($request);
        $invoice = DB::transaction(function () use ($data, $items) {
            $invoice = Invoice::create([...$data, 'number' => Invoice::nextNumber(), 'status' => 'draft']);
            $invoice->items()->createMany($items);

            return $invoice;
        }, 3);

        return $this->done('Invoice created.', "/office/invoices/{$invoice->id}");
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status === 'draft', 403, 'Only drafts can be edited.');
        [$data, $items] = $this->validated($request);
        DB::transaction(function () use ($invoice, $data, $items) {
            $invoice->update($data);
            $invoice->items()->delete();
            $invoice->items()->createMany($items);
        });

        return $this->done('Invoice updated.', "/office/invoices/{$invoice->id}");
    }

    public function status(Request $request, Invoice $invoice): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['sent', 'cancelled'])]])['status'];
        $allowed = $status === 'sent' ? $invoice->status === 'draft' : $invoice->status !== 'cancelled' && $invoice->payments()->doesntExist() && $invoice->credits()->doesntExist();
        abort_unless($allowed, 422, 'This change is not allowed.');

        if ($status === 'sent' || $invoice->status === 'sent') {
            // A sent invoice of a closed period can only be corrected with a credit note.
            $this->ledger->assertOpen($invoice->issued_on, 'status');
        }

        $invoice->update(['status' => $status]);

        return $this->done('Invoice updated.');
    }

    public function pay(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required'], 'withheld' => ['nullable'], 'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(self::METHODS)], 'reference' => ['nullable', 'string', 'max:255'], ...LedgerService::rules(),
        ]);
        $data['amount'] = $this->money($data['amount'], $invoice->currency, 'amount');
        $data['withheld'] = $this->money($data['withheld'] ?? 0, $invoice->currency, 'withheld', allowZero: true);

        if ($data['withheld'] > $data['amount']) {
            throw ValidationException::withMessages(['withheld' => 'The tax held back is a part of the amount.']);
        }

        DB::transaction(function () use ($invoice, $data, $request) {
            $locked = Invoice::with('client:id,name')->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status !== 'sent') {
                throw ValidationException::withMessages(['amount' => 'Payments can only be recorded on sent invoices.']);
            }

            if ($data['amount'] > $locked->balance()) {
                throw ValidationException::withMessages(['amount' => 'The payment is more than the balance due.']);
            }

            $payment = $locked->payments()->create([...Arr::except($data, ['account_id', 'account_amount']), 'recorded_by' => $request->user()->id]);
            $this->ledger->pay($payment, $data['amount'] - $data['withheld'], $locked->currency, $data, 'paid_on', 'invoice_payment', "{$locked->client->name}, {$locked->number}", $data['reference'] ?? null);
        });

        return $this->done('Payment recorded.');
    }

    public function pdf(Invoice $invoice): \Illuminate\Http\Response
    {
        return $this->invoices->pdf($invoice)->download("{$invoice->number}.pdf");
    }

    /** Emails the PDF to the client. A draft counts as sent from then on. */
    public function email(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:255'], 'message' => ['nullable', 'string', 'max:3000']]);
        abort_if($invoice->status === 'cancelled', 422, 'This invoice is cancelled.');

        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['to' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        $this->onlyOpenToSend($invoice);

        if (! $this->invoices->email($invoice, $data['to'], $data['message'] ?? null)) {
            throw ValidationException::withMessages(['to' => 'The email could not be sent. Check the mail settings and try again.']);
        }

        return $this->done("Invoice sent to {$data['to']}.");
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status === 'draft', 403, 'Only drafts can be deleted.');
        $invoice->delete();

        return $this->done('Draft deleted.', '/office/invoices');
    }

    public function destroyPayment(Invoice $invoice, int $payment): RedirectResponse
    {
        $payment = $invoice->payments()->findOrFail($payment);
        DB::transaction(function () use ($payment) {
            $this->ledger->undo($payment, $payment->paid_on);
            $payment->delete();
        });

        return $this->done('Payment removed.');
    }

    public function receipt(Invoice $invoice, int $payment): \Illuminate\Http\Response
    {
        $payment = $invoice->payments()->findOrFail($payment);
        $number = 'RCT-'.str_pad((string) $payment->id, 5, '0', STR_PAD_LEFT);

        return Pdf::loadView('pdf.receipt', ['invoice' => $invoice->load('client'), 'payment' => $payment, 'number' => $number, 'company' => Setting::company()])->download("{$number}.pdf");
    }

    private function onlyOpenToSend(Invoice $invoice): void
    {
        if ($invoice->status === 'draft') {
            $this->ledger->assertOpen($invoice->issued_on, 'status');
        }
    }

    private function form(?Invoice $invoice): Response
    {
        return Inertia::render('office/invoices/form', [
            'invoice' => $invoice,
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'projects' => Project::where('is_template', false)->orderBy('name')->get(['id', 'name', 'client_id']),
            'currencies' => config('office.currencies'),
            'prices' => PriceItem::where('active', true)->orderBy('name')->get(['id', 'name', 'description', 'unit_price', 'currency']),
        ]);
    }

    private function summary(Invoice $invoice): array
    {
        return [
            ...$invoice->only('id', 'number', 'client', 'currency', 'total'), 'issued_on' => $invoice->issued_on->toDateString(), 'due_on' => $invoice->due_on->toDateString(),
            'paid' => $invoice->paid(), 'balance' => $invoice->balance(), 'display_status' => $invoice->displayStatus(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'client_id' => ['required', 'exists:clients,id'], 'project_id' => ['nullable', 'exists:projects,id'],
            'issued_on' => ['required', 'date'], 'due_on' => ['required', 'date', 'after_or_equal:issued_on'],
            'notes' => ['nullable', 'string', 'max:3000'], ...$this->lineRules(),
        ]);

        return $this->priced($data);
    }
}
