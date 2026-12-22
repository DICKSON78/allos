<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Setting;
use App\Services\LedgerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Corrects a sent invoice, which itself can never change. */
class CreditNoteController extends Controller
{
    public function __construct(private LedgerService $ledger) {}

    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required'], 'issued_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$invoice->issued_on->toDateString()], 'reason' => ['required', 'string', 'max:255']]);
        $total = $this->money($data['amount'], $invoice->currency, 'amount');
        $this->ledger->assertOpen($data['issued_on'], 'issued_on');

        DB::transaction(function () use ($invoice, $data, $total, $request) {
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status !== 'sent') {
                throw ValidationException::withMessages(['amount' => 'Only a sent invoice needs a credit note.']);
            }

            if ($total > $locked->total - $locked->credited()) {
                throw ValidationException::withMessages(['amount' => 'This is more than what is left of the invoice.']);
            }

            // The tax follows the share of the invoice, so that crediting all of it gives back all of the tax.
            $tax = (int) round($locked->tax * (($locked->credited() + $total) / $locked->total)) - (int) $locked->credits->sum('tax');
            $locked->creditNotes()->create(['number' => CreditNote::nextNumber(), 'issued_on' => $data['issued_on'], 'reason' => $data['reason'], 'total' => $total, 'tax' => max(0, min($tax, $total)), 'created_by' => $request->user()->id]);
        }, 3);

        return $this->done('Credit note made.');
    }

    /** The number stays in use, so nobody wonders where it went. */
    public function cancel(CreditNote $note): RedirectResponse
    {
        $this->ledger->assertOpen($note->issued_on, 'note');
        abort_if($note->cancelled_at || $note->refund, 422, 'A credit note with a refund cannot be cancelled.');
        $note->update(['cancelled_at' => now()]);

        return $this->done('Credit note cancelled.');
    }

    /** Gives money back when the client had already paid. */
    public function refund(Request $request, CreditNote $note): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required'], 'refunded_on' => ['required', 'date', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:255'], ...LedgerService::rules()]);

        DB::transaction(function () use ($note, $data) {
            $invoice = Invoice::with('client:id,name')->lockForUpdate()->findOrFail($note->invoice_id);
            $amount = $this->money($data['amount'], $invoice->currency, 'amount');
            $note->refresh();
            abort_if($note->cancelled_at || $note->refund, 422, 'This credit note was refunded or cancelled already.');

            if ($amount > min($note->total, -$invoice->balance())) {
                throw ValidationException::withMessages(['amount' => 'The client has not paid that much too much.']);
            }

            $note->update(['refund' => $amount, 'refunded_on' => $data['refunded_on']]);
            $this->ledger->pay($note, -$amount, $invoice->currency, $data, 'refunded_on', 'refund', "Refund to {$invoice->client->name}, {$note->number}", $data['reference'] ?? null);
        });

        return $this->done('Refund recorded.');
    }

    public function undoRefund(CreditNote $note): RedirectResponse
    {
        abort_unless($note->refund, 422);
        DB::transaction(function () use ($note) {
            $this->ledger->undo($note, $note->refunded_on);
            $note->update(['refund' => 0, 'refunded_on' => null]);
        });

        return $this->done('Refund removed.');
    }

    public function pdf(CreditNote $note): Response
    {
        return Pdf::loadView('pdf.credit-note', ['note' => $note->load('invoice.client'), 'company' => Setting::company()])->download("{$note->number}.pdf");
    }
}
