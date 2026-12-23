<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Services\OrderService;
use App\Support\Csv;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What the company buys, from whom, and how well suppliers deliver. */
class PurchaseReportController extends Controller
{
    public function index(Request $request, OrderService $service): Response
    {
        [$year, $currency] = $this->period($request);
        $orders = PurchaseOrder::whereIn('status', PurchaseOrder::BOUND)->where('currency', $currency)->whereYear('created_at', $year);
        $ordered = (clone $orders)->selectRaw('month(created_at) as month, sum(committed) as total')->groupBy('month')->pluck('total', 'month');
        $billed = Bill::where(fn ($q) => $q->whereNotNull('purchase_order_id')->orWhereNotNull('purchase_request_id'))->where('status', 'approved')->where('currency', $currency)->whereYear('issued_on', $year)->selectRaw('month(issued_on) as month, sum(total) as total')->groupBy('month')->pluck('total', 'month');
        $done = (clone $orders)->whereNotNull('sent_at')->whereNotNull('completed_on')->get();
        $open = PurchaseOrder::whereIn('status', PurchaseOrder::COMING)->where('currency', $currency);

        return Inertia::render('office/purchases/report', [
            'year' => $year, 'currency' => $currency, 'currencies' => config('office.currencies'),
            'months' => collect(range(1, 12))->map(fn ($m) => ['month' => sprintf('%d-%02d', $year, $m), 'a' => (int) ($ordered[$m] ?? 0), 'b' => (int) ($billed[$m] ?? 0)]),
            'totals' => [
                'ordered' => (int) $ordered->sum(), 'open' => (int) (clone $open)->sum('total'), 'late' => PurchaseOrder::late()->count(),
                'days' => $done->isEmpty() ? null : (int) round($done->avg(fn ($o) => max(0, $o->sent_at->startOfDay()->diffInDays($o->completed_on)))),
            ],
            'suppliers' => $service->scores($year),
            'waiting' => PurchaseRequest::with('user:id,name')->where('status', 'approved')->oldest('id')->limit(20)->get(['id', 'number', 'title', 'user_id', 'currency', 'total', 'needed_by', 'created_at']),
            'late' => PurchaseOrder::late()->with('supplier:id,name')->orderBy('expected_on')->limit(20)->get(['id', 'number', 'supplier_id', 'expected_on', 'currency', 'total', 'status']),
            'rules' => Setting::purchasing(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$year] = $this->period($request);
        $day = fn ($d) => $d?->toDateString();

        return Csv::download("purchase-orders-{$year}", ['Order', 'Request', 'Supplier', 'Project', 'Department', 'Status', 'Written', 'Sent', 'Expected', 'Complete', 'Item', 'Ordered', 'Accepted', 'Rejected', 'Billed', 'Currency', 'Unit price', 'Amount without tax'],
            PurchaseOrder::with(['supplier:id,name', 'request:id,number', 'project:id,name', 'department:id,name', 'items' => fn ($q) => $q->counted()])->whereYear('created_at', $year)->orderBy('id')->get()->flatMap(fn (PurchaseOrder $o) => $o->items->map(fn ($i) => [
                $o->number, $o->request?->number, $o->supplier->name, $o->project?->name, $o->department?->name, $o->status, $day($o->created_at), $day($o->sent_at), $day($o->expected_on), $day($o->completed_on),
                $i->description, $i->quantity, $i->accepted, $i->rejected, $i->billed, $o->currency, $i->unit_price / 10 ** Money::decimals($o->currency), $i->quantity * $i->unit_price / 10 ** Money::decimals($o->currency),
            ])->all()));
    }

    /** The rules for buying. They count for orders that are sent for approval from now on. */
    public function rules(Request $request): RedirectResponse
    {
        $data = $request->validate(['quotes' => ['required', 'integer', 'between:1,10'], 'quotes_from' => ['nullable'], 'order_terms' => ['nullable', 'string', 'max:3000']]);
        $from = filled($data['quotes_from'] ?? null) ? $this->money($data['quotes_from'], 'TZS', 'quotes_from') : null;
        Setting::put(['quotes' => (string) $data['quotes'], 'quotes_from' => $from === null ? null : (string) $from, 'order_terms' => $data['order_terms'] ?? null]);

        return $this->done('Rules saved.');
    }

    /** @return array{int, string} */
    private function period(Request $request): array
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:2020,2100'], 'currency' => ['nullable', Rule::in(config('office.currencies'))]]);

        return [(int) ($data['year'] ?? now()->year), $data['currency'] ?? config('office.currency')];
    }
}
