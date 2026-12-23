<?php

namespace App\Services;

use App\Mail\InvoiceMail;
use App\Models\Bill;
use App\Models\Invoice;
use App\Models\RecurringInvoice;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\Repeats;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** The invoice as a PDF, sending it, and documents that repeat. */
class InvoiceService
{
    public function __construct(private ApprovalService $approvals) {}

    public function pdf(Invoice $invoice): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.invoice', ['invoice' => $invoice->load('client', 'items', 'payments', 'credits'), 'company' => Setting::company()]);
    }

    /** False when the mail server did not take the message. A draft counts as sent once it left. */
    public function email(Invoice $invoice, string $to, ?string $note = null): bool
    {
        $draft = $invoice->status === 'draft';
        $invoice->status = 'sent'; // The PDF must not say "draft".

        try {
            Mail::to($to)->send(new InvoiceMail($invoice, $note, $this->pdf($invoice)->output()));
        } catch (TransportExceptionInterface $e) {
            report($e);
            $invoice->status = $draft ? 'draft' : 'sent';

            return false;
        }

        if ($draft) {
            $invoice->save();
        }

        return true;
    }

    /** Makes every invoice that is due by today, also for days the server was off. */
    public function makeDue(): int
    {
        $made = 0;

        foreach (RecurringInvoice::where('active', true)->whereDate('next_on', '<=', today())->pluck('id') as $id) {
            for ($n = 0; $n < 24 && ($invoice = $this->makeNext($id)); $n++) {
                $made++;
                $plan = $invoice->recurring;
                $sent = $plan->email && $invoice->client->email && Setting::canSendMail() && $this->email($invoice, $invoice->client->email);
                Notification::send(User::active()->permission('finance.manage')->get(), new OfficeNotification(
                    $sent ? 'A recurring invoice was sent' : 'A recurring invoice is ready to send', "{$invoice->number}, {$invoice->client->name}", "/office/invoices/{$invoice->id}", mail: ! $sent));
            }
        }

        return $made;
    }

    private function makeNext(int $id): ?Invoice
    {
        return DB::transaction(function () use ($id) {
            $plan = RecurringInvoice::lockForUpdate()->find($id);

            if (! $plan?->active || $plan->next_on->isAfter(today()) || ($plan->ends_on && $plan->next_on->isAfter($plan->ends_on))) {
                return null;
            }

            $invoice = Invoice::create([
                ...$plan->only('client_id', 'project_id', 'currency', 'discount_basis_points', 'tax_basis_points', 'subtotal', 'discount', 'tax', 'total', 'notes'),
                'number' => Invoice::nextNumber(), 'status' => 'draft', 'issued_on' => $plan->next_on, 'due_on' => $plan->next_on->copy()->addDays($plan->due_days), 'recurring_invoice_id' => $plan->id,
            ]);
            $invoice->items()->createMany($plan->items);
            $next = Repeats::after($plan->next_on, $plan->repeats, $plan->repeat_day);
            $plan->update(['next_on' => $next, 'active' => ! $plan->ends_on || $next->lte($plan->ends_on)]);

            return $invoice->load('client', 'recurring', 'payments', 'credits');
        }, 3);
    }

    /** Copies bills that repeat, such as rent. The copy waits for approval like any other bill. */
    public function copyBills(): int
    {
        $made = 0;

        foreach (Bill::whereNotNull('repeats')->where('status', 'approved')->whereDate('next_on', '<=', today())->pluck('id') as $id) {
            $copy = DB::transaction(function () use ($id) {
                $bill = Bill::with('items')->lockForUpdate()->find($id);

                if (! $bill->repeats) {
                    return null;
                }

                $copy = $bill->replicate(['supplier_reference', 'purchase_request_id', 'purchase_order_id'])->fill([
                    'number' => Bill::nextNumber(), 'status' => 'pending', 'issued_on' => $bill->next_on, 'due_on' => $bill->next_on->copy()->addDays((int) $bill->issued_on->diffInDays($bill->due_on)),
                    'next_on' => Repeats::after($bill->next_on, $bill->repeats, $bill->repeat_day),
                ]);
                $copy->save();
                $copy->items()->createMany($bill->items->map->only('description', 'quantity', 'unit_price')->all());
                $bill->update(['repeats' => null, 'next_on' => null]);
                $copy->record("was made from {$bill->number}, which repeats");

                return $copy;
            }, 3);

            if ($copy) {
                $this->approvals->submitted($copy->load('user'));
                $made++;
            }
        }

        return $made;
    }
}
