<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\SalesActivity;
use App\Models\SalesTarget;
use App\Models\Segment;
use App\Models\Tag;
use App\Models\User;
use App\Services\ClientHistory;
use App\Services\DuplicateService;
use App\Support\Segments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The first page of sales, and what leads, clients and deals have in common: tags, segments, history and duplicates. */
class CrmController extends Controller
{
    public function overview(Request $request): Response
    {
        $data = $request->validate(['currency' => ['nullable', Rule::in(config('office.currencies'))], 'everyone' => ['nullable', 'boolean']]);
        $currency = $data['currency'] ?? config('office.currency');
        $me = $request->user()->id;
        $everyone = $request->boolean('everyone');
        $mine = fn ($q) => $q->when(! $everyone, fn ($m) => $m->where('owner_id', $me));
        $open = $mine(Deal::open()->with('stage:id,name,chance'))->where('currency', $currency)->get(['id', 'value', 'pipeline_stage_id', 'expected_on']);
        $first = today()->startOfMonth();
        $won = $mine(Deal::where('status', 'won'))->where('currency', $currency)->where('closed_at', '>=', $first)->get(['value', 'closed_at']);
        // Targets are set in shillings.
        $targets = $currency === 'TZS' ? SalesTarget::where('month', '>=', $first)->when(! $everyone, fn ($q) => $q->where('user_id', $me))->get() : collect();
        $likely = fn ($deals) => (int) round($deals->sum(fn ($d) => $d->value * $d->stage->chance / 100));
        $row = fn (string $key, $deals, int $won = 0, int $target = 0) => ['month' => $key, 'count' => $deals->count(), 'all' => (int) $deals->sum('value'), 'likely' => $likely($deals) + $won, 'won' => $won, 'target' => $target];
        $list = fn ($deals) => $deals->with('client:id,name', 'stage:id,name,chance', 'owner:id,name')->limit(8)->get(['id', 'title', 'client_id', 'pipeline_stage_id', 'owner_id', 'currency', 'value', 'expected_on', 'stage_since']);
        $since = now()->subDays(30);
        $done = SalesActivity::where('done_at', '>=', $since)->selectRaw('owner_id, type, count(*) as n')->groupBy('owner_id', 'type')->get()->groupBy('owner_id');
        $closed = Deal::where('closed_at', '>=', $since)->whereNotNull('owner_id')->selectRaw('owner_id, status, count(*) as n')->groupBy('owner_id', 'status')->get()->groupBy('owner_id');
        $added = Deal::where('created_at', '>=', $since)->whereNotNull('owner_id')->selectRaw('owner_id, count(*) as n')->groupBy('owner_id')->pluck('n', 'owner_id');

        return Inertia::render('office/crm/overview', [
            'everyone' => $everyone, 'currency' => $currency, 'currencies' => config('office.currencies'),
            'tiles' => [
                'late' => $mine(SalesActivity::whereNull('done_at'))->where('due_at', '<', now())->count(),
                'fresh' => Lead::where('status', 'new')->when(! $everyone, fn ($q) => $q->where(fn ($o) => $o->whereNull('owner_id')->orWhere('owner_id', $me)))->count(),
                'open' => (int) $open->sum('value'), 'likely' => $likely($open), 'cold' => $mine(Deal::cold())->count(),
            ],
            'forecast' => [
                $row('late', $open->filter(fn ($d) => ! $d->expected_on || $d->expected_on->lt($first))),
                ...collect(range(0, 5))->map(function ($i) use ($first, $open, $won, $targets, $row) {
                    $month = $first->addMonths($i);
                    $in = fn ($day) => $day && $day->format('Y-m') === $month->format('Y-m');

                    return $row($month->format('Y-m'), $open->filter(fn ($d) => $in($d->expected_on)), (int) $won->filter(fn ($d) => $in($d->closed_at))->sum('value'), (int) $targets->filter(fn ($t) => $in($t->month))->sum('amount'));
                }),
            ],
            'planned' => $mine(SalesActivity::with('lead:id,name,organization', 'client:id,name', 'deal:id,title', 'owner:id,name'))->whereNull('done_at')->where('due_at', '<=', today()->endOfDay())->orderBy('due_at')->limit(10)->get(),
            'leads' => Lead::with('owner:id,name')->where('status', 'new')->when(! $everyone, fn ($q) => $q->where(fn ($o) => $o->whereNull('owner_id')->orWhere('owner_id', $me)))->latest('id')->limit(8)->get(['id', 'name', 'organization', 'service', 'source', 'owner_id', 'created_at']),
            'cold' => $list($mine(Deal::cold())->orderBy('stage_since')),
            'closing' => $list($mine(Deal::open())->whereNotNull('expected_on')->where('expected_on', '<=', today()->endOfMonth())->orderBy('expected_on')),
            'team' => User::whereIn('id', $done->keys()->merge($closed->keys())->merge($added->keys())->unique())->orderBy('name')->get(['id', 'name'])->map(fn ($u) => [
                ...$u->only('id', 'name'), 'calls' => (int) ($done[$u->id] ?? collect())->whereIn('type', ['call', 'whatsapp', 'email'])->sum('n'), 'meetings' => (int) ($done[$u->id] ?? collect())->whereIn('type', ['meeting', 'visit', 'demo'])->sum('n'),
                'added' => (int) ($added[$u->id] ?? 0), 'won' => (int) ($closed[$u->id] ?? collect())->where('status', 'won')->sum('n'), 'lost' => (int) ($closed[$u->id] ?? collect())->where('status', 'lost')->sum('n'),
            ]),
            'types' => SalesActivity::TYPES, 'users' => User::options(),
        ]);
    }

    /** The next part of the history of a client, or one kind of it. */
    public function history(Request $request, Client $client, ClientHistory $history): JsonResponse
    {
        $data = $request->validate(['before' => ['nullable', 'date'], 'kind' => ['nullable', Rule::in(ClientHistory::KINDS)]]);

        return response()->json($history->of($client, $request->user(), array_filter([$data['kind'] ?? null]), $data['before'] ?? null));
    }

    public function tag(Request $request, string $on, int $id): RedirectResponse
    {
        $this->record($on, $id)->addTags([$request->validate(['name' => ['required', 'string', 'max:60', 'not_regex:/,/']])['name']]);

        return back();
    }

    public function untag(string $on, int $id, Tag $tag): RedirectResponse
    {
        $this->record($on, $id)->tags()->detach($tag->id);

        return back();
    }

    public function storeSegment(Request $request): RedirectResponse
    {
        $on = $request->validate(['on' => ['required', Rule::in(array_keys(Segments::ON))]])['on'];
        $data = $this->segment($request, $on);
        $segment = Segment::create([...$data, 'on' => $on]);

        return $this->done('Segment saved.', $this->page($segment));
    }

    public function updateSegment(Request $request, Segment $segment): RedirectResponse
    {
        $this->mayChange($request, $segment);
        $segment->update($this->segment($request, $segment->on));

        return $this->done('Segment saved.', $this->page($segment));
    }

    public function destroySegment(Request $request, Segment $segment): RedirectResponse
    {
        $this->mayChange($request, $segment);
        $segment->delete();

        return $this->done('Segment removed.', "/office/{$segment->on}s");
    }

    public function duplicates(Request $request, DuplicateService $service): Response
    {
        $on = $request->validate(['on' => ['nullable', 'in:client,lead']])['on'] ?? 'client';
        $groups = collect($service->find($on));
        $shown = $groups->take(50);
        $ids = $shown->pluck('ids')->flatten()->unique();
        $rows = $on === 'client'
            ? Client::with('owner:id,name')->withCount('contacts', 'deals', 'projects', 'invoices', 'tickets')->findMany($ids)
            : Lead::with('owner:id,name')->withCount('contacts')->findMany($ids);

        return Inertia::render('office/crm/duplicates', [
            'on' => $on, 'total' => $groups->count(),
            'groups' => $shown->map(fn ($g) => ['why' => $g['why'], 'rows' => $rows->whereIn('id', $g['ids'])->values()->map(fn ($r) => [
                ...$r->only('id', 'name', 'email', 'phone', 'status'), 'organization' => $on === 'lead' ? $r->organization : null, 'owner' => $r->owner?->name, 'created_at' => $r->created_at->toIso8601String(),
                'has' => collect($on === 'client' ? ['contacts', 'deals', 'projects', 'invoices', 'tickets'] : ['contacts'])->mapWithKeys(fn ($k) => [$k === 'contacts' && $on === 'lead' ? 'follow_ups' : $k => $r->{"{$k}_count"}])->filter(),
            ])])->values(),
        ]);
    }

    public function merge(Request $request, DuplicateService $service): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'in:client,lead'], 'keep' => ['required', 'integer'], 'gone' => ['required', 'integer', 'different:keep']]);
        $service->merge($this->record($data['on'], $data['keep']), $this->record($data['on'], $data['gone']));

        return $this->done('Put together.');
    }

    public function different(Request $request, DuplicateService $service): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'in:client,lead'], 'ids' => ['required', 'array', 'between:2,100'], 'ids.*' => ['integer']]);
        $service->different($data['on'], array_map(intval(...), $data['ids']));

        return $this->done('These stay apart.');
    }

    private function record(string $on, int $id): Model
    {
        return (Segments::ON[$on] ?? abort(404))::findOrFail($id);
    }

    private function page(Segment $segment): string
    {
        return "/office/{$segment->on}s?segment={$segment->id}";
    }

    /** What belongs to everybody is for those who set up sales. */
    private function mayChange(Request $request, Segment $segment): void
    {
        abort_unless($segment->user_id ? $segment->user_id === $request->user()->id : $request->user()->can('crm.admin'), 403);
    }

    private function segment(Request $request, string $on): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'match' => ['required', 'in:all,any'], 'rules' => ['required'], 'shared' => ['boolean']]);
        $shared = ($data['shared'] ?? false) && $request->user()->can('crm.admin');

        return ['name' => $data['name'], 'match' => $data['match'], 'rules' => Segments::clean($on, $data['rules']), 'user_id' => $shared ? null : $request->user()->id];
    }
}
