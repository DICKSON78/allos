<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\SupplierQuote;
use App\Services\OrderService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Asks suppliers for prices and keeps their answers side by side. */
class SupplierQuoteController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function ask(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $this->assertOpen($purchase);
        $data = $request->validate([
            'suppliers' => ['required', 'array', 'min:1', 'max:10'], 'suppliers.*' => ['distinct', Rule::exists('suppliers', 'id')->whereNull('blocked_at')],
            'answer_by' => ['required', 'date', 'after_or_equal:today'], 'message' => ['nullable', 'string', 'max:2000'], 'email' => ['boolean'],
        ]);
        $quotes = DB::transaction(function () use ($data, $purchase, $request) {
            $quotes = collect($data['suppliers'])->map(fn ($id) => $purchase->quotes()->updateOrCreate(['supplier_id' => $id], ['user_id' => $request->user()->id, 'asked_at' => now(), 'answer_by' => $data['answer_by']]));
            $purchase->record('asked for prices: '.Supplier::whereKey($data['suppliers'])->orderBy('name')->pluck('name')->join(', '));

            return $quotes;
        });

        if (! ($data['email'] ?? false)) {
            return $this->done('Saved. Download the letter for each supplier.');
        }

        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['email' => 'Saved, but email is not set up yet. An administrator can do it under Settings.']);
        }

        $company = Setting::company()['name'];
        $missed = $quotes->reject(function (SupplierQuote $q) use ($purchase, $data, $company) {
            $text = "Dear {$q->supplier->name},\n\n".(($data['message'] ?? null) ?: "Please send us your best prices for the items in the attached request. We need your answer by {$q->answer_by->format('j M Y')}.");

            return $q->supplier->email && $this->orders->email($q->supplier->email, "Request for prices {$purchase->number} from {$company}", $text, $this->orders->quotePdf($q)->output(), "{$purchase->number}.pdf");
        })->map(fn ($q) => $q->supplier->name);

        if ($missed->isNotEmpty()) {
            throw ValidationException::withMessages(['email' => "No email went to {$missed->join(', ')}. Check the address, or download the letter."]);
        }

        return $this->done('Suppliers were asked for prices.');
    }

    /** One answer for each supplier. Entering it again replaces the old one. */
    public function store(Request $request, PurchaseRequest $purchase): RedirectResponse
    {
        $this->assertOpen($purchase);
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->whereNull('blocked_at')], 'quoted_on' => ['required', 'date', 'before_or_equal:today'], 'valid_until' => ['nullable', 'date', 'after_or_equal:quoted_on'],
            'reference' => ['nullable', 'string', 'max:255'], 'delivery_days' => ['nullable', 'integer', 'between:0,730'], 'notes' => ['nullable', 'string', 'max:1000'],
            'prices' => ['required', 'array'], 'file' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')],
        ]);
        $items = $purchase->items()->get();
        // An empty price means that they do not have the item.
        $prices = $items->filter(fn ($i) => filled($data['prices'][$i->id] ?? null))->map(fn ($i) => ['purchase_item_id' => $i->id, 'unit_price' => $this->money($data['prices'][$i->id], $purchase->currency, "prices.{$i->id}")])->values();

        if ($prices->isEmpty()) {
            throw ValidationException::withMessages(['prices' => 'Enter at least one price.']);
        }

        $quote = DB::transaction(function () use ($data, $purchase, $prices, $items, $request) {
            $quote = $purchase->quotes()->updateOrCreate(['supplier_id' => $data['supplier_id']], [...array_diff_key($data, ['prices' => 1, 'file' => 1, 'supplier_id' => 1]), 'user_id' => $request->user()->id]);
            $quote->items()->delete();
            $quote->items()->createMany($prices);
            $purchase->record("entered the prices of {$quote->supplier->name}: ".Money::format($quote->load('items')->totalFor($items), $purchase->currency));

            return $quote;
        });

        if ($request->hasFile('file')) {
            $quote->attach($request->file('file'), $request->user()->id);
        }

        return $this->done('Prices saved.');
    }

    public function destroy(PurchaseRequest $purchase, SupplierQuote $quote): RedirectResponse
    {
        abort_unless($quote->purchase_request_id === $purchase->id, 404);
        $this->assertOpen($purchase);
        DB::transaction(function () use ($purchase, $quote) {
            AttachmentController::purge($quote);
            $purchase->record("removed the prices of {$quote->supplier->name}");
            $quote->delete();
        });

        return $this->done('Prices removed.');
    }

    public function pdf(PurchaseRequest $purchase, SupplierQuote $quote): Response
    {
        abort_unless($quote->purchase_request_id === $purchase->id, 404);

        return $this->orders->quotePdf($quote)->download("request-for-prices-{$purchase->number}.pdf");
    }

    private function assertOpen(PurchaseRequest $purchase): void
    {
        abort_unless(in_array($purchase->status, ['pending', 'approved', 'ordered'], true), 422, 'This request is closed.');
    }
}
