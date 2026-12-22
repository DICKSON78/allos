<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Concerns\PricesLines;
use App\Http\Controllers\Controller;
use App\Mail\InvoiceMail;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\PriceItem;
use App\Models\Project;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class InvoiceController extends Controller
{
    use PricesLines;

    public function index(): Response
    {
        return Inertia::render('office/invoices/index', [
            'invoices' => Invoice::with('client:id,name', 'payments')->latest('id')->paginate(30)->through($this->summary(...)),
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
        $invoice->load('client', 'project:id,name', 'quotation:id,number', 'items', 'payments.recorder:id,name');

        return Inertia::render('office/invoices/show', ['invoice' => [...$invoice->toArray(), ...$this->summary($invoice)]]);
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
        $allowed = $status === 'sent' ? $invoice->status === 'draft' : $invoice->status !== 'cancelled' && $invoice->payments()->doesntExist();
        abort_unless($allowed, 422, 'This change is not allowed.');
        $invoice->update(['status' => $status]);

        return $this->done('Invoice updated.');
    }

    public function pay(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required'], 'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(['bank', 'mobile_money', 'cash', 'card', 'cheque'])], 'reference' => ['nullable', 'string', 'max:255'],
        ]);
        $data['amount'] = $this->money($data['amount'], $invoice->currency, 'amount');

        DB::transaction(function () use ($invoice, $data, $request) {
            $locked = Invoice::with('payments')->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status !== 'sent') {
                throw ValidationException::withMessages(['amount' => 'Payments can only be recorded on sent invoices.']);
            }

            if ($data['amount'] > $locked->balance()) {
                throw ValidationException::withMessages(['amount' => 'The payment is more than the balance due.']);
            }

            $locked->payments()->create([...$data, 'recorded_by' => $request->user()->id]);
        });

        return $this->done('Payment recorded.');
    }

    public function pdf(Invoice $invoice): \Illuminate\Http\Response
    {
        return $this->document($invoice)->download("{$invoice->number}.pdf");
    }

    /** Emails the PDF to the client. A draft counts as sent from then on. */
    public function email(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:255'], 'message' => ['nullable', 'string', 'max:3000']]);
        abort_if($invoice->status === 'cancelled', 422, 'This invoice is cancelled.');

        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['to' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        $draft = $invoice->status === 'draft';
        $invoice->status = 'sent'; // The PDF must not say "draft".

        try {
            Mail::to($data['to'])->send(new InvoiceMail($invoice, $data['message'] ?? null, $this->document($invoice)->output()));
        } catch (TransportExceptionInterface $e) {
            report($e);

            throw ValidationException::withMessages(['to' => 'The email could not be sent. Check the mail settings and try again.']);
        }

        if ($draft) {
            $invoice->save();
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
        $invoice->payments()->findOrFail($payment)->delete();

        return $this->done('Payment removed.');
    }

    private function document(Invoice $invoice): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.invoice', ['invoice' => $invoice->load('client', 'items', 'payments'), 'company' => Setting::company()]);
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
