<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PriceItem;
use App\Models\Quotation;
use App\Models\SalesTarget;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** How sales are going, the monthly targets and the price list. */
class SalesReportController extends Controller
{
    public function index(Request $request): Response
    {
        $asked = $request->validate(['year' => ['nullable', 'integer', 'between:2020,2100'], 'currency' => ['nullable', Rule::in(config('office.currencies'))]]);
        $year = (int) ($asked['year'] ?? now()->year);
        $currency = $asked['currency'] ?? config('office.currency');
        $open = Deal::open()->where('currency', $currency)->with('stage')->get();
        $closed = Deal::whereIn('status', ['won', 'lost'])->where('currency', $currency)->whereYear('closed_at', $year)->get();
        [$won, $lost] = $closed->partition(fn ($d) => $d->status === 'won');
        // Targets are set in shillings.
        $targets = $currency === 'TZS' ? SalesTarget::whereYear('month', $year)->get() : collect();
        $quotes = Quotation::whereYear('sent_at', $year)->where('status', '!=', 'replaced')->get(['status', 'currency', 'total', 'valid_until']);
        $people = User::whereIn('id', collect([...$open->pluck('owner_id'), ...$closed->pluck('owner_id'), ...$targets->pluck('user_id')])->filter()->unique())->orderBy('name')->get(['id', 'name']);
        $leads = Lead::whereYear('created_at', $year)->selectRaw("source, count(*) as added, sum(status = 'converted') as converted, sum(status = 'lost') as lost")->groupBy('source')->get()->keyBy('source');

        return Inertia::render('office/sales/report', [
            'year' => $year, 'currency' => $currency, 'currencies' => config('office.currencies'),
            'pipelines' => Pipeline::choices()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'stages' => $this->way($p, $open, $year, $currency)]),
            'won' => ['count' => $won->count(), 'value' => (int) $won->sum('value'), 'days' => $won->isEmpty() ? null : (int) round($won->avg(fn ($d) => $d->created_at->diffInDays($d->closed_at)))],
            'lost' => ['count' => $lost->count(), 'value' => (int) $lost->sum('value')],
            'likely' => (int) round($open->sum(fn ($d) => $d->value * $d->stage->chance / 100)),
            'months' => collect(range(1, 12))->map(fn ($m) => ['month' => sprintf('%d-%02d', $year, $m), 'won' => (int) $won->filter(fn ($d) => $d->closed_at->month === $m)->sum('value'), 'target' => (int) $targets->filter(fn ($t) => $t->month->month === $m)->sum('amount')]),
            'people' => $people->map(fn ($p) => [
                ...$p->only('id', 'name'), 'open' => (int) $open->where('owner_id', $p->id)->sum('value'), 'won' => (int) $won->where('owner_id', $p->id)->sum('value'),
                'won_count' => $won->where('owner_id', $p->id)->count(), 'lost_count' => $lost->where('owner_id', $p->id)->count(), 'target' => (int) $targets->where('user_id', $p->id)->sum('amount'),
            ]),
            'leads' => ['added' => (int) $leads->sum('added'), 'converted' => (int) $leads->sum('converted'), 'lost' => (int) $leads->sum('lost')],
            'sources' => collect(Lead::SOURCES)->map(fn ($s) => ['source' => $s, 'added' => (int) ($leads[$s]->added ?? 0), 'converted' => (int) ($leads[$s]->converted ?? 0), 'won' => $won->where('source', $s)->count(), 'value' => (int) $won->where('source', $s)->sum('value')])->filter(fn ($s) => $s['added'] || $s['won'])->values(),
            'reasons' => $lost->countBy(fn ($d) => $d->lost_reason ?? 'other')->sortDesc()->map(fn ($n, $r) => ['reason' => $r, 'count' => $n])->values(),
            'quotations' => $quotes->groupBy('currency')->map(fn ($q, $c) => ['currency' => $c, 'sent' => $q->count(), 'accepted' => $q->where('status', 'accepted')->count(), 'total' => (int) $q->sum('total'), 'accepted_total' => (int) $q->where('status', 'accepted')->sum('total')])->values(),
            'users' => User::options(),
        ]);
    }

    /**
     * What is in each stage now, how many deals of this year got there, and how long they stayed.
     *
     * @param  Collection<int, Deal>  $open
     * @return Collection<int, array<string, mixed>>
     */
    private function way(Pipeline $pipeline, Collection $open, int $year, string $currency): Collection
    {
        $position = $pipeline->stages->pluck('position', 'id');
        $deals = Deal::where('pipeline_id', $pipeline->id)->where('currency', $currency)->whereYear('created_at', $year)->with(['moves' => fn ($q) => $q->orderBy('moved_at')->orderBy('id')])->get();
        $days = [];
        // Somebody who starts in the second stage has passed the first one.
        $far = $deals->map(function ($d) use ($position, &$days) {
            foreach ($d->moves as $i => $m) {
                if (! $m->result && isset($d->moves[$i + 1])) {
                    $days[$m->pipeline_stage_id][] = $m->moved_at->diffInHours($d->moves[$i + 1]->moved_at) / 24;
                }
            }

            return $d->status === 'won' ? PHP_INT_MAX : $d->moves->max(fn ($m) => $position[$m->pipeline_stage_id] ?? -1);
        });

        return $pipeline->stages->map(function ($s) use ($open, $far, $days) {
            $here = $open->where('pipeline_stage_id', $s->id);
            $value = (int) $here->sum('value');

            return [
                'id' => $s->id, 'name' => $s->name, 'chance' => $s->chance, 'count' => $here->count(), 'value' => $value, 'weighted' => intdiv($value * $s->chance, 100),
                'reached' => $far->filter(fn ($f) => $f >= $s->position)->count(), 'days' => isset($days[$s->id]) ? round(array_sum($days[$s->id]) / count($days[$s->id]), 1) : null,
            ];
        });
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
