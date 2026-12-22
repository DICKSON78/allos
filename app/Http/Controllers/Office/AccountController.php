<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountEntry;
use App\Services\LedgerService;
use App\Support\Csv;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bank accounts, cash boxes and mobile money, and every movement in them. */
class AccountController extends Controller
{
    public function __construct(private LedgerService $ledger) {}

    public function index(): Response
    {
        return Inertia::render('office/finance/accounts', [
            'accounts' => Account::withSum('entries as moved', 'amount')->withCount(['entries', 'entries as unchecked_count' => fn ($q) => $q->whereNull('checked_at')])->orderByDesc('active')->orderBy('name')->get()
                ->map(fn ($a) => [...$a->toArray(), 'balance' => $a->opening_balance + (int) $a->moved]),
            'currencies' => config('office.currencies'), 'kinds' => Account::KINDS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = Account::create($this->validated($request));

        return $this->done('Account added.', "/office/accounts/{$account->id}");
    }

    public function update(Request $request, Account $account): RedirectResponse
    {
        $data = $this->validated($request, $account);

        if ($account->entries()->exists() && $data['currency'] !== $account->currency) {
            throw ValidationException::withMessages(['currency' => 'There is money recorded in this account already, so its currency has to stay.']);
        }

        if ($account->entries()->where('happened_on', '<', $data['opened_on'])->exists()) {
            throw ValidationException::withMessages(['opened_on' => 'There are entries before this date.']);
        }

        if ($account->opening_balance !== $data['opening_balance']) {
            $this->ledger->assertOpen($account->opened_on, 'opening_balance');
        }

        $account->update($data);

        return $this->done('Account updated.');
    }

    public function destroy(Account $account): RedirectResponse
    {
        abort_if($account->entries()->exists(), 422, 'This account has entries. Switch it off instead, so the books stay complete.');
        $account->delete();

        return $this->done('Account removed.', '/office/accounts');
    }

    public function show(Request $request, Account $account): Response
    {
        $month = $this->month($request);
        [$opening, $entries] = $this->entries($account, $month);

        return Inertia::render('office/finance/account', [
            'account' => [...$account->toArray(), 'balance' => $account->balance()], 'month' => $month->format('Y-m'), 'opening' => $opening, 'entries' => $entries,
            'checked' => $account->opening_balance + (int) $account->entries()->whereNotNull('checked_at')->sum('amount'),
            'unchecked' => $account->entries()->whereNull('checked_at')->count(),
            'accounts' => Account::choices(), 'currencies' => config('office.currencies'), 'kinds' => Account::KINDS,
            'categories' => ['in' => [...AccountEntry::INCOME, ...AccountEntry::OTHER_IN], 'out' => [...AccountEntry::COSTS, ...AccountEntry::OTHER_OUT]],
        ]);
    }

    public function export(Request $request, Account $account): StreamedResponse
    {
        $month = $this->month($request);
        [$opening, $entries] = $this->entries($account, $month);
        $plain = fn (int $n) => number_format($n / 10 ** Money::decimals($account->currency), Money::decimals($account->currency), '.', '');

        return Csv::download(Str::slug($account->name)."-{$month->format('Y-m')}", ['Date', 'Description', 'Category', 'Reference', 'In', 'Out', 'Balance', 'Checked'], [
            [$month->toDateString(), 'Opening balance', '', '', '', '', $plain($opening), ''],
            ...$entries->map(fn ($e) => [$e['happened_on'], $e['description'], Str::headline($e['category']), $e['reference'], $e['amount'] > 0 ? $plain($e['amount']) : '', $e['amount'] < 0 ? $plain(-$e['amount']) : '', $plain($e['balance']), $e['checked_at'] ? 'yes' : ''])->all(),
        ]);
    }

    /** Money that does not belong to an invoice, bill, claim or payroll, such as bank charges. */
    public function storeEntry(Request $request, Account $account): RedirectResponse
    {
        [$amount, $data] = $this->entry($request, $account);
        abort_unless($account->active, 422, 'This account is switched off.');
        DB::transaction(fn () => $this->ledger->move($account, $amount, $data['happened_on'], $data['category'], $data['description'], $data['reference'] ?? null));

        return $this->done('Entry added.');
    }

    /** An entry that comes from a payment can only move to another account or get another reference. */
    public function updateEntry(Request $request, AccountEntry $entry): RedirectResponse
    {
        abort_if($entry->transfer, 422, 'Remove the transfer and enter it again.');
        $this->ledger->assertOpen($entry->happened_on, 'happened_on');
        abort_if($entry->checked_at, 422, 'This was checked against the bank statement. Take the check off first.');

        if ($entry->source_id) {
            $data = $request->validate(['reference' => ['nullable', 'string', 'max:255'], 'account_id' => ['required', Rule::exists('accounts', 'id')->where('active', true)->where('currency', $entry->account->currency)]], ['account_id.exists' => 'Choose an account in the same currency.']);
            DB::transaction(function () use ($data, $entry) {
                $to = Account::lockForUpdate()->findOrFail($data['account_id']);

                if ($to->id !== $entry->account_id) {
                    $this->ledger->assertCovers($to, $entry->amount);
                }

                $entry->update($data);
            });

            return $this->done('Entry updated.');
        }

        [$amount, $data] = $this->entry($request, $entry->account);
        $this->ledger->assertOpen($data['happened_on'], 'happened_on');
        DB::transaction(function () use ($entry, $amount, $data) {
            $this->ledger->assertCovers(Account::lockForUpdate()->find($entry->account_id), $amount - $entry->amount);
            $entry->update([...$data, 'amount' => $amount]);
        });

        return $this->done('Entry updated.');
    }

    public function destroyEntry(AccountEntry $entry): RedirectResponse
    {
        abort_if($entry->source_id !== null, 422, 'This entry comes from a payment. Remove the payment itself.');
        $this->ledger->assertOpen($entry->happened_on, 'payment');
        DB::transaction(function () use ($entry) {
            foreach ($entry->transfer ? AccountEntry::where('transfer', $entry->transfer)->get() : [$entry] as $one) {
                $this->ledger->remove($one);
            }
        });

        return $this->done('Entry removed.');
    }

    public function transfer(Request $request): RedirectResponse
    {
        $active = Rule::exists('accounts', 'id')->where('active', true);
        $data = $request->validate([
            'from_id' => ['required', $active], 'to_id' => ['required', $active, 'different:from_id'], 'amount' => ['required'], 'received' => ['nullable'],
            'happened_on' => ['required', 'date', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:255'],
        ], ['to_id.different' => 'Choose two different accounts.']);
        [$from, $to] = [Account::find($data['from_id']), Account::find($data['to_id'])];
        $sent = $this->money($data['amount'], $from->currency, 'amount');
        $received = $from->currency === $to->currency ? $sent : $this->ledger->parse($data['received'] ?? '', $to->currency, 'received', "{$to->name} is in {$to->currency}. Write the amount that arrived.");

        DB::transaction(function () use ($from, $to, $sent, $received, $data) {
            $key = (string) Str::uuid();
            $this->ledger->move($from, -$sent, $data['happened_on'], 'transfer', "To {$to->name}", $data['reference'] ?? null, transfer: $key);
            $this->ledger->move($to, $received, $data['happened_on'], 'transfer', "From {$from->name}", $data['reference'] ?? null, transfer: $key);
        });

        return $this->done('Money moved.');
    }

    /** Ticks entries that are on the bank statement. */
    public function check(Request $request, Account $account): RedirectResponse
    {
        $data = $request->validate(['entry_ids' => ['required', 'array', 'max:1000'], 'entry_ids.*' => ['integer'], 'checked' => ['required', 'boolean']]);
        $account->entries()->whereIn('id', $data['entry_ids'])->update($data['checked'] ? ['checked_at' => now(), 'checked_by' => $request->user()->id] : ['checked_at' => null, 'checked_by' => null]);

        return $this->done('Saved.');
    }

    private function month(Request $request): CarbonImmutable
    {
        return CarbonImmutable::parse(($request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m')).'-01');
    }

    /** @return array{int, Collection<int, array<string, mixed>>} */
    private function entries(Account $account, CarbonImmutable $month): array
    {
        $balance = $opening = $account->balance($month->toDateString());
        $entries = $account->entries()->with('creator:id,name')->whereBetween('happened_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])->orderBy('happened_on')->orderBy('id')->get()
            ->map(function (AccountEntry $e) use (&$balance) {
                return [...$e->toArray(), 'balance' => $balance += $e->amount, 'source_type' => $e->source_type ? class_basename($e->source_type) : null];
            });

        return [$opening, $entries];
    }

    /** @return array{int, array<string, mixed>} */
    private function entry(Request $request, Account $account): array
    {
        $in = $request->input('direction') === 'in';
        $data = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])], 'amount' => ['required'], 'happened_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$account->opened_on->toDateString()],
            'category' => ['required', Rule::in($in ? [...AccountEntry::INCOME, ...AccountEntry::OTHER_IN] : [...AccountEntry::COSTS, ...AccountEntry::OTHER_OUT])],
            'description' => ['required', 'string', 'max:250'], 'reference' => ['nullable', 'string', 'max:255'],
        ], ['category.in' => 'Choose a category for money that goes '.($in ? 'in' : 'out').'.', 'happened_on.after_or_equal' => "{$account->name} starts on {$account->opened_on->format('j M Y')}."]);
        $amount = $this->money($data['amount'], $account->currency, 'amount');
        unset($data['direction'], $data['amount']);

        return [$in ? $amount : -$amount, $data];
    }

    private function validated(Request $request, ?Account $account = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('accounts')->ignore($account)], 'kind' => ['required', Rule::in(Account::KINDS)], 'currency' => ['required', Rule::in(config('office.currencies'))],
            'bank' => ['nullable', 'string', 'max:255'], 'number' => ['nullable', 'string', 'max:60'], 'opening_balance' => ['nullable'], 'opened_on' => ['required', 'date', 'before_or_equal:today'], 'active' => ['boolean'],
        ]);
        $opening = trim((string) ($data['opening_balance'] ?? '0'));
        $minus = str_starts_with($opening, '-');
        $data['opening_balance'] = ($minus ? -1 : 1) * $this->money(ltrim($opening, '-'), $data['currency'], 'opening_balance', allowZero: true);

        if ($minus && $data['kind'] !== 'bank') {
            throw ValidationException::withMessages(['opening_balance' => 'Only a bank account can start below zero.']);
        }

        return $data;
    }
}
