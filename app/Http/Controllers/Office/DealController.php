<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\PriceItem;
use App\Models\SalesActivity;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\SalesService;
use App\Support\Csv;
use App\Support\Money;
use App\Support\Segments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DealController extends Controller
{
    /** Open deals of one pipeline, and those closed in the last 90 days unless everything is asked for. */
    public function index(Request $request): Response
    {
        $request->validate(['pipeline' => ['nullable', 'integer']]);
        $pipelines = Pipeline::choices();
        $pipeline = $pipelines->find($request->integer('pipeline')) ?? $pipelines->first();
        $asked = Segments::asked($request, 'deal');
        $all = $request->boolean('all');
        $deals = Deal::with('client:id,name', 'owner:id,name', 'tags:id,name,color')->where('pipeline_id', $pipeline?->id)
            ->withMin(['contacts as next_due' => fn ($q) => $q->whereNull('done_at')], 'due_at')->withCount('quotations')
            ->when(! $all, fn ($q) => $q->where(fn ($o) => $o->where('deals.status', 'open')->orWhere('closed_at', '>=', now()->subDays(90))));

        return Inertia::render('office/deals/index', [
            'deals' => Segments::apply($deals, 'deal', $asked['rules'], $asked['match'])->latest('id')->limit(2000)->get(),
            'cold' => Deal::cold()->where('pipeline_id', $pipeline?->id)->pluck('id'),
            'pipelines' => $pipelines->map->only('id', 'name'), 'pipeline' => $pipeline?->id, 'stages' => $pipeline?->stages->map(self::stage(...)) ?? [],
            'all' => $all, 'segments' => Segments::bar($request, 'deal', $asked), ...$this->choices(),
        ]);
    }

    public function show(Deal $deal): Response
    {
        $deal->load('client:id,name,status', 'client.contacts:id,client_id,name', 'contact:id,name,email,phone,position', 'lead:id,name,organization,message', 'owner:id,name', 'stage', 'tags:id,name,color', 'attachments.user:id,name');

        return Inertia::render('office/deals/show', [
            'deal' => $deal, 'cold' => Deal::cold()->whereKey($deal->id)->exists(),
            'stages' => $deal->pipeline->stages->map(self::stage(...)),
            ...CrmEmailController::panel($deal),
            'contacts' => $deal->contacts()->whereNull('crm_email_id')->with('owner:id,name')->orderByRaw('done_at IS NOT NULL')->orderBy('due_at')->orderByDesc('done_at')->get(),
            'quotations' => $deal->quotations()->latest('id')->get()->map(fn ($q) => [...$q->only('id', 'number', 'title', 'currency', 'total'), 'issued_on' => $q->issued_on->toDateString(), 'display_status' => $q->displayStatus()]),
            'activities' => $deal->activities()->with('user:id,name')->latest('id')->limit(100)->get(),
            'types' => SalesActivity::TYPES, ...$this->choices(),
        ]);
    }

    public function store(Request $request, SalesService $sales): RedirectResponse
    {
        $deal = $sales->create($this->validated($request));
        $this->tellOwner($deal, null, $request->user());

        return $this->done('Deal added.', $deal->url());
    }

    public function update(Request $request, Deal $deal, SalesService $sales): RedirectResponse
    {
        $data = $this->validated($request, $deal);
        $before = $deal->owner_id;
        $stage = PipelineStage::find($data['pipeline_stage_id'] ?? null);
        unset($data['pipeline_stage_id']);
        DB::transaction(function () use ($deal, $data, $stage, $sales) {
            $deal->fill($data);
            $changed = array_keys($deal->getDirty());
            $deal->save();
            $changed && $deal->record('changed '.implode(', ', array_map(fn ($c) => str_replace(['_id', '_'], ['', ' '], $c), $changed)));
            $stage && $deal->status === 'open' && $sales->move($deal, $stage);
        });
        $this->tellOwner($deal, $before, $request->user());

        return $this->done('Deal updated.');
    }

    public function destroy(Deal $deal): RedirectResponse
    {
        if ($deal->quotations()->exists()) {
            throw ValidationException::withMessages(['deal' => 'This deal has quotations, so it has to stay. Mark it as lost instead.']);
        }

        DB::transaction(function () use ($deal) {
            AttachmentController::purge($deal);
            $deal->activities()->delete();
            $deal->delete();
        });

        return $this->done('Deal deleted.', '/office/deals');
    }

    /** To another stage, or out of them as won or lost. */
    public function move(Request $request, Deal $deal, SalesService $sales): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::when(! in_array($request->input('to'), ['won', 'lost'], true), ['integer', 'exists:pipeline_stages,id'])],
            'lost_reason' => ['nullable', 'required_if:to,lost', Rule::in(Lead::LOST_REASONS)], 'lost_note' => ['nullable', 'string', 'max:255'],
        ], ['lost_reason.required_if' => 'Say why it was lost. The report uses it.']);

        match ($data['to']) {
            'won' => $sales->win($deal),
            'lost' => $sales->lose($deal, $data['lost_reason'], $data['lost_note'] ?? null),
            default => $sales->move($deal, PipelineStage::findOrFail($data['to'])),
        };

        return back();
    }

    public function attach(Request $request, Deal $deal): RedirectResponse
    {
        $deal->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(Deal $deal, int $file): RedirectResponse
    {
        AttachmentController::remove($deal->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    public function export(Request $request): StreamedResponse
    {
        $asked = Segments::asked($request, 'deal');
        $fields = CustomField::of('deal');

        return Csv::download('deals-'.today()->toDateString(), ['Deal', 'Client', 'Pipeline', 'Stage', 'Status', 'Responsible', 'Currency', 'Value', 'Chance (%)', 'Expected close', 'Source', 'Lost because', 'Tags', 'Added', 'Closed', ...$fields->pluck('label')],
            Segments::apply(Deal::with('client:id,name', 'pipeline:id,name', 'stage', 'owner:id,name', 'tags'), 'deal', $asked['rules'], $asked['match'])->orderBy('id')->lazy()->map(fn ($d) => [
                $d->title, $d->client->name, $d->pipeline->name, $d->stage->name, $d->status, $d->owner?->name, $d->currency, $d->value / 10 ** Money::decimals($d->currency), $d->status === 'open' ? $d->stage->chance : '', $d->expected_on?->toDateString(), $d->source,
                $d->lost_reason, $d->tags->pluck('name')->implode(', '), $d->created_at->toDateString(), $d->closed_at?->toDateString(), ...$fields->map(fn ($f) => $d->custom[$f->key] ?? ''),
            ]));
    }

    public static function stage(PipelineStage $s): array
    {
        return $s->only('id', 'name', 'chance', 'cold_days', 'todo', 'todo_days', 'on_quote');
    }

    private function tellOwner(Deal $deal, ?int $before, User $by): void
    {
        if ($deal->owner_id && $deal->owner_id !== $before && $deal->owner_id !== $by->id) {
            User::active()->find($deal->owner_id)?->notify(new OfficeNotification('Deal assigned to you', $deal->title, $deal->url(), mail: true));
        }
    }

    /** @return array<string, mixed> */
    private function choices(): array
    {
        return [
            'clients' => Client::orderBy('name')->get(['id', 'name']), 'users' => User::options(), 'sources' => Lead::SOURCES, 'reasons' => Lead::LOST_REASONS, 'currencies' => config('office.currencies'),
            'services' => PriceItem::where('active', true)->orderBy('name')->pluck('name'), 'custom' => CustomField::of('deal'),
            'allStages' => Pipeline::choices()->flatMap(fn ($p) => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => "{$p->name}: {$s->name}"]))->values(),
        ];
    }

    private function validated(Request $request, ?Deal $deal = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'client_id' => ['required', 'exists:clients,id'], 'contact_id' => ['nullable', Rule::exists('contacts', 'id')->where('client_id', $request->input('client_id'))],
            'pipeline_stage_id' => ['nullable', 'exists:pipeline_stages,id'], 'owner_id' => ['nullable', $this->activeUser()], 'currency' => ['required', Rule::in(config('office.currencies'))], 'value' => ['nullable'],
            'expected_on' => ['nullable', 'date'], 'source' => ['sometimes', Rule::in(Lead::SOURCES)], 'notes' => ['nullable', 'string', 'max:5000'], ...CustomField::formRules('deal'),
        ], ['contact_id.exists' => 'This person belongs to another client.']);
        $data['value'] = $this->money(($data['value'] ?? null) ?: 0, $data['currency'], 'value', true);

        return CustomField::gather('deal', array_filter($data, fn ($v, $k) => $k !== 'pipeline_stage_id' || $v, ARRAY_FILTER_USE_BOTH), $deal?->custom);
    }
}
