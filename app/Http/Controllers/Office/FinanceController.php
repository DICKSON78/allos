<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Mail\StatementMail;
use App\Models\Account;
use App\Models\Bill;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Setting;
use App\Services\FinanceReport;
use App\Services\LedgerService;
use App\Support\Csv;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** The state of the money as a whole. */
class FinanceController extends Controller
{
    public function __construct(private FinanceReport $books) {}

    public function index(Request $request): Response
    {
        $currency = $this->currency($request);
        $invoices = Invoice::with('client:id,name')->where('status', 'sent')->where('currency', $currency)->get()->filter(fn ($i) => $i->balance() > 0)->sortBy('due_on');
        $bills = Bill::with('supplier:id,name')->where('status', 'approved')->where('currency', $currency)->get()->filter(fn ($b) => $b->balance() > 0)->sortBy('due_on');
        $row = fn ($d, $party) => [...$d->only('id', 'number'), 'party' => $party->name, 'due_on' => $d->due_on->toDateString(), 'balance' => $d->balance(), 'late' => $d->late()];
        $soon = fn ($docs) => (int) $docs->filter(fn ($d) => $d->due_on->lte(today()->addDays(30)))->sum(fn ($d) => $d->balance());

        return Inertia::render('office/finance/index', [
            'currency' => $currency, 'currencies' => config('office.currencies'),
            'accounts' => Account::where('active', true)->withSum('entries as moved', 'amount')->orderBy('name')->get()->map(fn ($a) => [...$a->only('id', 'name', 'kind', 'currency'), 'balance' => $a->opening_balance + (int) $a->moved]),
            'owedToUs' => (int) $invoices->sum(fn ($i) => $i->balance()), 'weOwe' => (int) $bills->sum(fn ($b) => $b->balance()),
            'late' => (int) $invoices->filter(fn ($i) => $i->late())->sum(fn ($i) => $i->balance()),
            'soon' => ['in' => $soon($invoices), 'out' => $soon($bills)],
            'flow' => $this->books->cashFlow(CarbonImmutable::today()->startOfMonth()->subMonths(11), CarbonImmutable::today(), $currency),
            'collect' => $invoices->take(8)->map(fn ($i) => $row($i, $i->client))->values(), 'pay' => $bills->take(8)->map(fn ($b) => $row($b, $b->supplier))->values(),
            'pending' => Bill::where('status', 'pending')->count(), 'closedUntil' => LedgerService::closedUntil(),
        ]);
    }

    public function ageing(Request $request): Response
    {
        $currency = $this->currency($request);

        return Inertia::render('office/finance/ageing', [
            'currency' => $currency, 'currencies' => config('office.currencies'), 'clients' => $this->books->ageing('clients', $currency), 'suppliers' => $this->books->ageing('suppliers', $currency),
            'mail' => Setting::canSendMail(),
        ]);
    }

    public function exportAgeing(Request $request): StreamedResponse
    {
        $currency = $this->currency($request);
        $side = $request->validate(['side' => ['required', Rule::in(['clients', 'suppliers'])]])['side'];

        return Csv::download("{$side}-ageing-".today()->toDateString(), ['Name', 'Currency', 'Not due yet', '1-30 days late', '31-60 days', '61-90 days', 'Over 90 days', 'Credit', 'Total'],
            $this->books->ageing($side, $currency)->map(fn ($r) => [$r['name'], $currency, ...array_map(fn ($k) => $this->plain($r[$k], $currency), ['not_due', 'd30', 'd60', 'd90', 'older', 'credit', 'total'])]));
    }

    public function report(Request $request): Response
    {
        [$from, $to, $currency] = [...$this->range($request), $this->currency($request)];
        $lines = $this->books->result($from, $to, $currency);

        return Inertia::render('office/finance/report', [
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'currency' => $currency, 'currencies' => config('office.currencies'),
            'rows' => $this->rows($from, $to, $currency, $lines),
            'months' => $lines->groupBy('month')->map(fn ($g, $m) => ['month' => $m, 'income' => (int) $g->where('side', 'income')->sum('amount'), 'cost' => (int) $g->where('side', 'cost')->sum('amount')])->sortKeys()->values(),
            'taxes' => $this->books->taxes($from, $to, $currency), 'unbilled' => $this->books->receivedWithoutBill(), 'closedUntil' => LedgerService::closedUntil(),
        ]);
    }

    public function exportReport(Request $request): StreamedResponse
    {
        [$from, $to, $currency] = [...$this->range($request), $this->currency($request)];
        $rows = $this->rows($from, $to, $currency);
        $total = fn (string $side, string $key) => array_sum(array_column(array_filter($rows, fn ($r) => $r['side'] === $side), $key));

        return Csv::download("income-and-spending-{$from->toDateString()}-{$to->toDateString()}", ['Group', 'Line', 'Currency', "{$from->toDateString()} to {$to->toDateString()}", 'Same dates a year earlier'], [
            ...array_map(fn ($r) => [ucfirst($r['side']), Str::headline($r['category']), $currency, $this->plain($r['amount'], $currency), $this->plain($r['before'], $currency)], $rows),
            ['Result', '', $currency, $this->plain($total('income', 'amount') - $total('cost', 'amount'), $currency), $this->plain($total('income', 'before') - $total('cost', 'before'), $currency)],
        ]);
    }

    public function statement(Request $request, Client $client): \Illuminate\Http\Response
    {
        return $this->statementPdf($client, ...[...$this->range($request), $this->currency($request)])->download('statement-'.Str::slug($client->name).'.pdf');
    }

    public function emailStatement(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate(['to_email' => ['required', 'email', 'max:255'], 'message' => ['nullable', 'string', 'max:3000']]);

        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['to_email' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        [$from, $to, $currency] = [...$this->range($request), $this->currency($request)];
        $balance = $this->books->statement($client->id, $from, $to, $currency)['closing'];

        try {
            Mail::to($data['to_email'])->send(new StatementMail($client, Money::format($balance, $currency), $data['message'] ?? null, $this->statementPdf($client, $from, $to, $currency)->output()));
        } catch (TransportExceptionInterface $e) {
            report($e);

            throw ValidationException::withMessages(['to_email' => 'The email could not be sent. Check the mail settings and try again.']);
        }

        return $this->done("Statement sent to {$data['to_email']}.");
    }

    /** Locks everything up to a day, once the accountant is done with it. An empty date opens the books again. */
    public function close(Request $request): RedirectResponse
    {
        $until = $request->validate(['until' => ['nullable', 'date', 'before:today']])['until'] ?? null;
        Setting::put(['books_closed_until' => $until ? CarbonImmutable::parse($until)->toDateString() : null]);

        return $this->done($until ? 'The books are closed until that day.' : 'The books are open.');
    }

    private function statementPdf(Client $client, CarbonImmutable $from, CarbonImmutable $to, string $currency): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.statement', ['client' => $client, 'company' => Setting::company(), 'statement' => $this->books->statement($client->id, $from, $to, $currency), 'ageing' => $this->books->ageing('clients', $currency)->firstWhere('id', $client->id)]);
    }

    /** One line for each category, next to the same dates a year earlier. */
    private function rows(CarbonImmutable $from, CarbonImmutable $to, string $currency, $lines = null): array
    {
        $sum = fn ($lines) => $lines->groupBy(fn ($l) => "{$l['side']}|{$l['category']}")->map(fn ($g) => (int) $g->sum('amount'));
        $now = $sum($lines ?? $this->books->result($from, $to, $currency));
        $before = $sum($this->books->result($from->subYearNoOverflow(), $to->subYearNoOverflow(), $currency));

        return $now->keys()->merge($before->keys())->unique()->map(function ($key) use ($now, $before) {
            [$side, $category] = explode('|', $key);

            return ['id' => $key, 'side' => $side, 'category' => $category, 'amount' => $now[$key] ?? 0, 'before' => $before[$key] ?? 0];
        })->sortByDesc('amount')->values()->all();
    }

    private function plain(int $amount, string $currency): string
    {
        return number_format($amount / 10 ** Money::decimals($currency), Money::decimals($currency), '.', '');
    }

    private function currency(Request $request): string
    {
        return $request->validate(['currency' => ['nullable', Rule::in(config('office.currencies'))]])['currency'] ?? config('office.currencies')[0];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return [CarbonImmutable::parse($data['from'] ?? now()->startOfYear())->startOfDay(), CarbonImmutable::parse($data['to'] ?? now())->startOfDay()];
    }
}
