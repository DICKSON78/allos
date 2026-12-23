<?php

namespace App\Services;

use App\Models\AccountEntry;
use App\Models\Bill;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Reads the books: what was earned and spent, who owes whom, and tax. Each currency is counted by itself. */
class FinanceReport
{
    /**
     * Income and costs by the date of the document, whether paid or not.
     *
     * @return Collection<int, array{side: string, category: string, month: string, amount: int}>
     */
    public function result(CarbonImmutable $from, CarbonImmutable $to, string $currency): Collection
    {
        // Without a VRN the company cannot claim VAT back, so it is part of the cost.
        $net = Setting::company()['vrn'] ? 'subtotal - discount' : 'total';
        $range = [$from->toDateString(), $to->toDateString()];
        $lines = collect();
        $add = function (string $side, $query, string $date, string $amount, string $category, int $sign = 1) use ($lines, $range) {
            $rows = $query->whereBetween($date, $range)->selectRaw("date_format({$date}, '%Y-%m') as month, {$category} as category, sum({$amount}) as amount")->groupBy('month', 'category')->toBase()->get();
            $rows->each(fn ($r) => $lines->push(['side' => $side, 'category' => $r->category, 'month' => $r->month, 'amount' => $sign * (int) $r->amount]));
        };

        $add('income', Invoice::where('status', 'sent')->where('currency', $currency), 'issued_on', 'subtotal - discount', "'sales'");
        $add('income', CreditNote::whereNull('cancelled_at')->join('invoices', 'invoices.id', '=', 'credit_notes.invoice_id')->where('currency', $currency), 'credit_notes.issued_on', 'credit_notes.total - credit_notes.tax', "'credit_notes'", -1);
        $add('cost', Expense::whereIn('status', ['approved', 'paid'])->where('currency', $currency), 'spent_on', 'amount', 'category');
        $add('cost', Bill::where('status', 'approved')->where('currency', $currency), 'issued_on', $net, 'category');
        $entries = fn (array $categories) => AccountEntry::whereNull('source_id')->whereIn('category', $categories)->join('accounts', 'accounts.id', '=', 'account_entries.account_id')->where('accounts.currency', $currency);
        $add('income', $entries(AccountEntry::INCOME), 'happened_on', 'amount', 'category');
        $add('cost', $entries(AccountEntry::COSTS), 'happened_on', 'amount', 'category', -1);

        if ($currency === 'TZS') {
            $slips = fn () => Payslip::join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')->whereIn('payroll_runs.status', ['approved', 'paid']);
            $add('cost', $slips(), 'payroll_runs.month', 'gross', "'salaries'");
            $add('cost', $slips(), 'payroll_runs.month', 'nssf_employer + wcf', "'employer_contributions'");
            $add('cost', PayrollRun::whereIn('status', ['approved', 'paid']), 'month', 'sdl', "'employer_contributions'");
        }

        return $lines;
    }

    /**
     * Open balances of clients or suppliers by how late they are.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function ageing(string $side, string $currency): Collection
    {
        $open = $side === 'clients'
            ? Invoice::with('client:id,name,email')->where('status', 'sent')->where('currency', $currency)->get()
            : Bill::with('supplier:id,name,email')->where('status', 'approved')->where('currency', $currency)->get();

        return $open->filter(fn ($d) => $d->balance() !== 0)->groupBy($side === 'clients' ? 'client_id' : 'supplier_id')->map(function (Collection $docs) use ($side) {
            $party = $side === 'clients' ? $docs->first()->client : $docs->first()->supplier;
            $row = ['id' => $party->id, 'name' => $party->name, 'email' => $party->email, 'count' => $docs->count(), ...array_fill_keys(['not_due', 'd30', 'd60', 'd90', 'older', 'credit'], 0)];

            foreach ($docs as $doc) {
                $days = $doc->late() ? (int) $doc->due_on->diffInDays(today()) : 0;
                $row[match (true) {
                    $doc->balance() < 0 => 'credit', $days < 1 => 'not_due', $days <= 30 => 'd30', $days <= 60 => 'd60', $days <= 90 => 'd90', default => 'older',
                }] += $doc->balance();
            }

            return [...$row, 'total' => $docs->sum(fn ($d) => $d->balance())];
        })->sortByDesc('total')->values();
    }

    /** VAT on documents of the period, and withholding tax on payments of the period. */
    public function taxes(CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $sum = fn ($query, string $date, string $column) => (int) $query->where('currency', $currency)->whereBetween($date, $range)->sum($column);
        $out = $sum(Invoice::where('status', 'sent'), 'issued_on', 'tax') - $sum(CreditNote::whereNull('cancelled_at')->join('invoices', 'invoices.id', '=', 'credit_notes.invoice_id'), 'credit_notes.issued_on', 'credit_notes.tax');
        $in = $sum(Bill::where('status', 'approved'), 'issued_on', 'tax');

        return [
            'vat_out' => $out, 'vat_in' => $in, 'vat_registered' => (bool) Setting::company()['vrn'],
            'withheld_by_clients' => $sum(Invoice::join('payments', 'payments.invoice_id', '=', 'invoices.id'), 'payments.paid_on', 'payments.withheld'),
            'withheld_from_suppliers' => $sum(Bill::join('bill_payments', 'bill_payments.bill_id', '=', 'bills.id'), 'bill_payments.paid_on', 'bill_payments.withheld'),
        ];
    }

    /** Money in and out of the accounts each month. Moving money between own accounts does not count. */
    public function cashFlow(CarbonImmutable $from, CarbonImmutable $to, string $currency): Collection
    {
        $rows = AccountEntry::join('accounts', 'accounts.id', '=', 'account_entries.account_id')->where('accounts.currency', $currency)->whereNull('transfer')->whereBetween('happened_on', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("date_format(happened_on, '%Y-%m') as month, sum(greatest(amount, 0)) as money_in, -sum(least(amount, 0)) as money_out")->groupBy('month')->toBase()->get()->keyBy('month');

        return collect(range(0, (int) $from->startOfMonth()->diffInMonths($to->startOfMonth())))->map(function ($n) use ($from, $rows) {
            $month = $from->startOfMonth()->addMonths($n)->format('Y-m');

            return ['month' => $month, 'in' => (int) ($rows[$month]->money_in ?? 0), 'out' => (int) ($rows[$month]->money_out ?? 0)];
        });
    }

    /** Goods that arrived but whose bill was never entered, so the cost is missing in the report. */
    public function receivedWithoutBill(): int
    {
        $unbilled = fn ($query) => $query->whereDoesntHave('bills', fn ($q) => $q->whereNotIn('status', ['cancelled', 'rejected']))->count();

        return $unbilled(PurchaseRequest::where('status', 'received')->whereDoesntHave('orders', fn ($q) => $q->whereIn('status', PurchaseOrder::BOUND)))
            + $unbilled(PurchaseOrder::whereIn('status', ['partly_received', 'received', 'closed']));
    }

    /** Lines of a client's account between two dates: invoices add, payments and credit notes take off. */
    public function statement(int $clientId, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $invoices = Invoice::with('creditNotes')->where('client_id', $clientId)->where('currency', $currency)->where('status', 'sent')->whereDate('issued_on', '<=', $to)->get();
        $lines = $invoices->flatMap(fn (Invoice $i) => [
            ['date' => $i->issued_on, 'text' => "Invoice {$i->number}, due {$i->due_on->format('j M Y')}", 'amount' => $i->total],
            ...$i->payments->map(fn ($p) => ['date' => $p->paid_on, 'text' => "Payment for {$i->number}".($p->reference ? ", {$p->reference}" : ''), 'amount' => -$p->amount]),
            ...$i->credits->map(fn ($c) => ['date' => $c->issued_on, 'text' => "Credit note {$c->number} for {$i->number}", 'amount' => -$c->total]),
            ...$i->credits->where('refund', '>', 0)->map(fn ($c) => ['date' => $c->refunded_on, 'text' => "Refund for {$c->number}", 'amount' => $c->refund]),
        ])->filter(fn ($l) => $l['date']->toDateString() <= $to->toDateString())->sortBy(fn ($l) => $l['date']->toDateString())->values();
        [$before, $shown] = $lines->partition(fn ($l) => $l['date']->toDateString() < $from->toDateString());
        $balance = $opening = (int) $before->sum('amount');

        return ['opening' => $opening, 'lines' => $shown->values()->map(function ($l) use (&$balance) {
            return [...$l, 'balance' => $balance += $l['amount']];
        }), 'closing' => (int) $lines->sum('amount'), 'currency' => $currency, 'from' => $from, 'to' => $to];
    }
}
