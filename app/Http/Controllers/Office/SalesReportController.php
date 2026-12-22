<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\PriceItem;
use App\Models\Quotation;
use App\Models\SalesTarget;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** How sales are going, the monthly targets and the price list. */
class SalesReportController extends Controller
{
    public function index(Request $request): Response
    {
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'between:2020,2100']])['year'] ?? now()->year);
        $open = Lead::open()->get(['id', 'status', 'value', 'owner_id', 'expected_on']);
        $closed = Lead::whereIn('status', ['won', 'lost'])->whereYear('closed_at', $year)->get(['id', 'status', 'value', 'owner_id', 'source', 'lost_reason', 'created_at', 'closed_at']);
        [$won, $lost] = $closed->partition(fn ($l) => $l->status === 'won');
        $added = Lead::whereYear('created_at', $year)->selectRaw('source, count(*) as total')->groupBy('source')->pluck('total', 'source');
        $targets = SalesTarget::whereYear('month', $year)->get();
        $quotes = Quotation::whereYear('sent_at', $year)->where('status', '!=', 'replaced')->get(['status', 'currency', 'total', 'valid_until']);
        $people = User::whereIn('id', collect([...$open->pluck('owner_id'), ...$closed->pluck('owner_id'), ...$targets->pluck('user_id')])->filter()->unique())->orderBy('name')->get(['id', 'name']);

        return Inertia::render('office/sales/report', [
            'year' => $year,
            'stages' => collect(Lead::CHANCE)->map(function ($chance, $status) use ($open) {
                $value = (int) $open->where('status', $status)->sum('value');

                return ['status' => $status, 'chance' => $chance, 'count' => $open->where('status', $status)->count(), 'value' => $value, 'weighted' => intdiv($value * $chance, 100)];
            })->values(),
            'won' => ['count' => $won->count(), 'value' => (int) $won->sum('value'), 'days' => $won->isEmpty() ? null : (int) round($won->avg(fn ($l) => $l->created_at->diffInDays($l->closed_at)))],
            'lost' => ['count' => $lost->count(), 'value' => (int) $lost->sum('value')],
            'months' => collect(range(1, 12))->map(fn ($m) => ['month' => sprintf('%d-%02d', $year, $m), 'won' => (int) $won->filter(fn ($l) => $l->closed_at->month === $m)->sum('value'), 'target' => (int) $targets->filter(fn ($t) => $t->month->month === $m)->sum('amount')]),
            'people' => $people->map(fn ($p) => [
                ...$p->only('id', 'name'), 'open' => (int) $open->where('owner_id', $p->id)->sum('value'), 'won' => (int) $won->where('owner_id', $p->id)->sum('value'),
                'won_count' => $won->where('owner_id', $p->id)->count(), 'lost_count' => $lost->where('owner_id', $p->id)->count(), 'target' => (int) $targets->where('user_id', $p->id)->sum('amount'),
            ]),
            'sources' => collect(Lead::SOURCES)->map(fn ($s) => ['source' => $s, 'added' => (int) ($added[$s] ?? 0), 'won' => $won->where('source', $s)->count(), 'value' => (int) $won->where('source', $s)->sum('value')])->filter(fn ($s) => $s['added'] || $s['won'])->values(),
            'reasons' => $lost->countBy(fn ($l) => $l->lost_reason ?? 'other')->sortDesc()->map(fn ($n, $r) => ['reason' => $r, 'count' => $n])->values(),
            'quotations' => $quotes->groupBy('currency')->map(fn ($q, $c) => ['currency' => $c, 'sent' => $q->count(), 'accepted' => $q->where('status', 'accepted')->count(), 'total' => (int) $q->sum('total'), 'accepted_total' => (int) $q->where('status', 'accepted')->sum('total')])->values(),
            'targets' => $targets->map(fn ($t) => [...$t->only('id', 'user_id', 'amount'), 'month' => $t->month->format('Y-m')])->values(),
            'users' => User::options(),
        ]);
    }

    /** The same amount for one month, or for every month of the year. */
    public function storeTarget(Request $request): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', $this->activeUser()], 'month' => ['required', 'date_format:Y-m'], 'amount' => ['required'], 'whole_year' => ['boolean']]);
        $amount = $this->money($data['amount'], 'TZS', 'amount');
        [$year, $month] = explode('-', $data['month']);

        foreach (($data['whole_year'] ?? false) ? range(1, 12) : [(int) $month] as $m) {
            SalesTarget::updateOrCreate(['user_id' => $data['user_id'], 'month' => sprintf('%s-%02d-01', $year, $m)], ['amount' => $amount]);
        }

        return $this->done('Target saved.');
    }

    public function destroyTargets(Request $request, User $user, int $year): RedirectResponse
    {
        SalesTarget::where('user_id', $user->id)->whereYear('month', $year)->delete();

        return $this->done('Targets removed.');
    }

    public function prices(): Response
    {
        return Inertia::render('office/sales/prices', ['prices' => PriceItem::orderByDesc('active')->orderBy('name')->get(), 'currencies' => config('office.currencies')]);
    }

    public function storePrice(Request $request): RedirectResponse
    {
        PriceItem::create($this->price($request));

        return $this->done('Price added.');
    }

    public function updatePrice(Request $request, PriceItem $price): RedirectResponse
    {
        $price->update($this->price($request));

        return $this->done('Price updated.');
    }

    public function destroyPrice(PriceItem $price): RedirectResponse
    {
        $price->delete();

        return $this->done('Price removed. Quotations and invoices keep theirs.');
    }

    private function price(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:255'], 'unit' => ['nullable', 'string', 'max:40'],
            'currency' => ['required', Rule::in(config('office.currencies'))], 'unit_price' => ['required'], 'active' => ['boolean'],
        ]);

        return [...$data, 'unit_price' => $this->money($data['unit_price'], $data['currency'], 'unit_price')];
    }
}
