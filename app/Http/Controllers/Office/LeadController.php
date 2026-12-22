<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Lead;
use App\Models\PriceItem;
use App\Models\SalesActivity;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\SalesService;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadController extends Controller
{
    /** Open leads, and those closed in the last 90 days unless everything is asked for. */
    public function index(Request $request): Response
    {
        $all = $request->boolean('all');

        return Inertia::render('office/leads/index', [
            'leads' => Lead::with('owner:id,name', 'client:id,name')->withCount('quotations')
                ->withMin(['contacts as next_due' => fn ($q) => $q->whereNull('done_at')], 'due_at')
                ->when(! $all, fn ($q) => $q->where(fn ($o) => $o->open()->orWhere('closed_at', '>=', now()->subDays(90))))
                ->latest('id')->limit(2000)->get(),
            'all' => $all, 'chance' => Lead::CHANCE, ...$this->choices(),
        ]);
    }

    public function show(Lead $lead): Response
    {
        $same = fn ($q) => $q->where(fn ($o) => $o->where('email', $lead->email)->when($lead->phone, fn ($p) => $p->orWhere('phone', $lead->phone)));

        return Inertia::render('office/leads/show', [
            'lead' => $lead->load('owner:id,name', 'client:id,name', 'attachments.user:id,name'),
            'contacts' => $lead->contacts()->with('owner:id,name')->orderByRaw('done_at IS NOT NULL')->orderBy('due_at')->orderByDesc('done_at')->get(),
            'quotations' => $lead->quotations()->latest('id')->get()->map(fn ($q) => [...$q->only('id', 'number', 'title', 'currency', 'total'), 'issued_on' => $q->issued_on->toDateString(), 'display_status' => $q->displayStatus()]),
            'activities' => $lead->activities()->with('user:id,name')->latest('id')->limit(100)->get(),
            'similar' => [
                'leads' => $same(Lead::whereKeyNot($lead->id))->latest('id')->limit(5)->get(['id', 'name', 'organization', 'status']),
                'clients' => $lead->client_id ? [] : $same(Client::query())->limit(5)->get(['id', 'name']),
            ],
            'chance' => Lead::CHANCE, 'types' => SalesActivity::TYPES, ...$this->choices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $lead = DB::transaction(function () use ($data) {
            $lead = Lead::create($data);
            $lead->record('added the lead');

            return $lead;
        });
        $this->tellOwner($lead, null, $request->user());

        return $this->done('Lead added.', "/office/leads/{$lead->id}");
    }

    public function update(Request $request, Lead $lead, SalesService $sales): RedirectResponse
    {
        $data = $this->validated($request, $lead);
        $before = $lead->owner_id;
        $status = $data['status'];
        unset($data['status']);
        DB::transaction(function () use ($lead, $data, $status, $sales) {
            $lead->fill($data);
            $changed = array_keys($lead->getDirty());
            $lead->save();

            if ($changed) {
                $lead->record('changed '.implode(', ', array_map(fn ($c) => str_replace(['_id', '_'], ['', ' '], $c), $changed)));
            }

            $this->setStatus($lead, $status, $sales);
        });
        $this->tellOwner($lead, $before, $request->user());

        return $this->done('Lead updated.');
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        if ($lead->quotations()->exists()) {
            throw ValidationException::withMessages(['lead' => 'This lead has quotations, so it has to stay. Mark it as lost instead.']);
        }

        DB::transaction(function () use ($lead) {
            AttachmentController::purge($lead);
            $lead->activities()->delete();
            $lead->delete();
        });

        return $this->done('Lead deleted.', '/office/leads');
    }

    public function move(Request $request, Lead $lead, SalesService $sales): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Lead::STATUSES)],
            'lost_reason' => ['nullable', 'required_if:status,lost', Rule::in(Lead::LOST_REASONS)], 'lost_note' => ['nullable', 'string', 'max:255'],
        ], ['lost_reason.required_if' => 'Say why it was lost. The report uses it.']);
        DB::transaction(function () use ($lead, $data, $sales) {
            if ($data['status'] === 'lost') {
                $lead->update(['lost_reason' => $data['lost_reason'], 'lost_note' => $data['lost_note'] ?? null]);
            }

            $this->setStatus($lead, $data['status'], $sales);
        });

        return back();
    }

    public function convert(Lead $lead, SalesService $sales): RedirectResponse
    {
        $client = $sales->win($lead);

        return $this->done('Lead converted to client.', "/office/clients/{$client->id}");
    }

    public function attach(Request $request, Lead $lead): RedirectResponse
    {
        $lead->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(Lead $lead, int $file): RedirectResponse
    {
        AttachmentController::remove($lead->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    public function export(): StreamedResponse
    {
        return Csv::download('leads-'.today()->toDateString(), ['Name', 'Organization', 'Email', 'Phone', 'Interested in', 'Source', 'Status', 'Responsible', 'Expected value (TZS)', 'Expected close', 'Lost because', 'Added', 'Closed'],
            Lead::with('owner:id,name')->orderBy('id')->lazy()->map(fn ($l) => [$l->name, $l->organization, $l->email, $l->phone, $l->service, $l->source, $l->status, $l->owner?->name, $l->value, $l->expected_on?->toDateString(), $l->lost_reason, $l->created_at->toDateString(), $l->closed_at?->toDateString()]));
    }

    public function importTemplate(): StreamedResponse
    {
        return Csv::download('leads-template', ['name', 'organization', 'email', 'phone', 'service', 'source', 'value', 'notes'], [['Asha Juma', 'Example Ltd', 'asha@example.com', '+255 700 000 000', 'Software Development', 'referral', 5000000, 'Wants a demo']]);
    }

    /** Adds every line, or none when one of them is wrong. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:2048']]);
        $rows = Csv::read($request->file('file'), ['name', 'email']);
        $leads = [];

        foreach ($rows as $n => $row) {
            $row = [...array_intersect_key($row, array_flip(['name', 'organization', 'email', 'phone', 'service', 'source', 'value', 'notes']))];
            $row['source'] = mb_strtolower($row['source'] ?? '') ?: 'manual';
            $check = validator($row, array_intersect_key($this->rules(null), $row));

            if ($check->fails()) {
                throw ValidationException::withMessages(['file' => 'Line '.($n + 2).': '.$check->errors()->first()]);
            }

            try {
                $leads[] = [...$row, 'value' => $this->money(($row['value'] ?? null) ?: 0, 'TZS', 'value', true), 'status' => 'new', 'owner_id' => $request->user()->id];
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['file' => 'Line '.($n + 2).': '.$e->getMessage()]);
            }
        }

        DB::transaction(fn () => array_map(fn ($l) => Lead::create($l)->record('imported the lead'), $leads));

        return $this->done(count($leads).' leads imported.');
    }

    private function setStatus(Lead $lead, string $status, SalesService $sales): void
    {
        if ($status === $lead->status) {
            return;
        }

        if ($status === 'won') {
            $sales->win($lead);

            return;
        }

        $lead->update(['status' => $status, 'closed_at' => $status === 'lost' ? now() : null, ...($status === 'lost' ? [] : ['lost_reason' => null, 'lost_note' => null])]);
        $lead->record("moved it to {$status}");
    }

    private function tellOwner(Lead $lead, ?int $before, User $by): void
    {
        if ($lead->owner_id && $lead->owner_id !== $before && $lead->owner_id !== $by->id) {
            User::active()->find($lead->owner_id)?->notify(new OfficeNotification('Lead assigned to you', $lead->title(), "/office/leads/{$lead->id}", mail: true));
        }
    }

    /** @return array<string, mixed> */
    private function choices(): array
    {
        return ['statuses' => Lead::STATUSES, 'sources' => Lead::SOURCES, 'reasons' => Lead::LOST_REASONS, 'users' => User::options(), 'services' => PriceItem::where('active', true)->orderBy('name')->pluck('name')];
    }

    /** @return array<string, mixed> */
    private function rules(?Lead $lead): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'organization' => ['nullable', 'string', 'max:255'], 'service' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:5000'],
            'source' => ['sometimes', Rule::in(Lead::SOURCES)], 'value' => ['nullable'], 'expected_on' => ['nullable', 'date'], 'owner_id' => ['nullable', $this->activeUser()],
            // Winning and losing need more than a status, so those have their own buttons.
            'status' => ['required', Rule::in(array_unique([...array_keys(Lead::CHANCE), $lead?->status ?? 'new']))],
        ];
    }

    private function validated(Request $request, ?Lead $lead = null): array
    {
        $data = $request->validate($this->rules($lead));

        return [...$data, 'value' => $this->money(($data['value'] ?? null) ?: 0, 'TZS', 'value', true)];
    }
}
