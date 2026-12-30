<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Lead;
use App\Models\SalesActivity;
use App\Models\User;
use App\Services\ClientHistory;
use App\Support\Csv;
use App\Support\Segments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Clients and the people who work there. */
class ClientController extends Controller
{
    private const TABLES = ['projects', 'contracts', 'tickets', 'invoices', 'quotations', 'recurringInvoices', 'deals'];

    public function clients(Request $request): Response
    {
        $filter = $request->validate(['status' => ['nullable', Rule::in(Client::STATUSES)], 'search' => ['nullable', 'string', 'max:100']]);
        $asked = Segments::asked($request, 'client');
        $like = '%'.addcslashes($filter['search'] ?? '', '%_\\').'%';
        $clients = Client::with('owner:id,name', 'tags:id,name,color')->withCount(['projects', 'contacts', 'deals as open_deals' => fn ($q) => $q->where('deals.status', 'open')])
            ->withMax(['salesActivities as last_contact' => fn ($q) => $q->whereNotNull('done_at')], 'done_at')
            ->when($filter['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filter['search'] ?? null, fn ($q) => $q->where(fn ($o) => $o->whereAny(['name', 'email', 'phone', 'industry'], 'like', $like)->orWhereHas('contacts', fn ($c) => $c->whereAny(['name', 'email', 'phone'], 'like', $like))));

        return Inertia::render('office/clients/index', [
            'clients' => Segments::apply($clients, 'client', $asked['rules'], $asked['match'])->orderBy('name')->paginate(50)->withQueryString(),
            'status' => $filter['status'] ?? null, 'search' => $filter['search'] ?? '', 'statuses' => Client::STATUSES, 'segments' => Segments::bar($request, 'client', $asked),
            'users' => User::options(), 'sources' => Lead::SOURCES, 'custom' => CustomField::of('client'),
        ]);
    }

    /** The people at all clients. */
    public function contacts(Request $request): Response
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? '';
        $like = '%'.addcslashes($search, '%_\\').'%';

        return Inertia::render('office/clients/contacts', [
            'contacts' => Contact::with('client:id,name')->when($search !== '', fn ($q) => $q->where(fn ($o) => $o->whereAny(['name', 'email', 'phone', 'position'], 'like', $like)->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like))))
                ->orderBy('name')->orderBy('id')->paginate(50)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function client(Request $request, Client $client, ClientHistory $history): Response
    {
        return Inertia::render('office/clients/show', [
            'client' => $client->load(['owner:id,name', 'tags:id,name,color', 'contacts' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('name'), 'attachments.user:id,name', 'projects' => fn ($q) => $q->visibleTo($request->user())]),
            'canDelete' => ! $this->isUsed($client),
            ...CrmEmailController::panel($client),
            'lastContact' => $client->salesActivities()->max('done_at'),
            'planned' => $client->salesActivities()->with('owner:id,name', 'deal:id,title')->whereNull('done_at')->orderBy('due_at')->limit(50)->get(),
            'history' => $history->of($client, $request->user()), 'kinds' => $history->allowed($request->user()),
            'deals' => $client->deals()->with('stage:id,name,chance', 'owner:id,name')->orderByRaw("deals.status = 'open' desc")->latest('id')->get(['id', 'title', 'status', 'currency', 'value', 'pipeline_stage_id', 'owner_id', 'expected_on', 'closed_at']),
            'quotations' => $client->quotations()->latest('id')->get()->map(fn ($q) => [...$q->only('id', 'number', 'title', 'currency', 'total'), 'issued_on' => $q->issued_on->toDateString(), 'display_status' => $q->displayStatus()]),
            'contracts' => $request->user()->can('contracts.view') ? $client->contracts()->with('client:id,name', 'owner:id,name')->latest('id')->get()->map(ContractController::row(...)) : null,
            'tickets' => TicketController::panel($client->tickets(), $request->user()),
            'types' => SalesActivity::TYPES, 'users' => User::options(), 'sources' => Lead::SOURCES, 'custom' => CustomField::of('client'),
            'invoices' => $request->user()->can('finance.manage')
                ? $client->invoices()->latest('id')->get()->map(fn ($i) => [...$i->only('id', 'number', 'currency', 'total'), 'display_status' => $i->displayStatus()]) : [],
        ]);
    }

    public function storeClient(Request $request): RedirectResponse
    {
        $client = Client::create($this->clientData($request));
        $client->record('added the client');

        return $this->done('Client added.', "/office/clients/{$client->id}");
    }

    public function updateClient(Request $request, Client $client): RedirectResponse
    {
        $client->update($this->clientData($request, $client));

        return $this->done('Client updated.');
    }

    public function destroyClient(Client $client): RedirectResponse
    {
        abort_if($this->isUsed($client), 422, 'A client with deals, projects, contracts, tickets, quotations or invoices cannot be deleted.');
        DB::transaction(function () use ($client) {
            AttachmentController::purge($client);
            $client->emails()->get()->each(AttachmentController::purge(...));
            $client->activities()->delete();
            $client->delete();
        });

        return $this->done('Client deleted.', '/office/clients');
    }

    public function attach(Request $request, Client $client): RedirectResponse
    {
        $client->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(Client $client, int $file): RedirectResponse
    {
        AttachmentController::remove($client->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    public function storeContact(Request $request, Client $client): RedirectResponse
    {
        $this->onlyPrimary($client->contacts()->create($this->contact($request)));

        return $this->done('Contact added.');
    }

    public function updateContact(Request $request, Contact $contact): RedirectResponse
    {
        $contact->update($this->contact($request));
        $this->onlyPrimary($contact);

        return $this->done('Contact updated.');
    }

    private function contact(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'position' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'is_primary' => ['boolean'],
        ]);
    }

    private function onlyPrimary(Contact $contact): void
    {
        if ($contact->is_primary) {
            Contact::where('client_id', $contact->client_id)->whereKeyNot($contact->id)->update(['is_primary' => false]);
        }
    }

    private function isUsed(Client $client): bool
    {
        return array_any(self::TABLES, fn ($t) => $client->{$t}()->exists());
    }

    public function export(Request $request): StreamedResponse
    {
        $asked = Segments::asked($request, 'client');
        $fields = CustomField::of('client');

        return Csv::download('clients-'.today()->toDateString(), ['Name', 'Email', 'Phone', 'Address', 'TIN', 'Industry', 'Website', 'Status', 'Source', 'Responsible', 'Tags', 'Contact person', 'Contact email', 'Contact phone', 'Added', ...$fields->pluck('label')],
            Segments::apply(Client::with('owner:id,name', 'tags', 'contacts'), 'client', $asked['rules'], $asked['match'])->orderBy('id')->lazy()->map(function ($c) use ($fields) {
                $person = $c->contacts->sortByDesc('is_primary')->first();

                return [$c->name, $c->email, $c->phone, $c->address, $c->tax_id, $c->industry, $c->website, $c->status, $c->source, $c->owner?->name, $c->tags->pluck('name')->implode(', '), $person?->name, $person?->email, $person?->phone, $c->created_at->toDateString(), ...$fields->map(fn ($f) => $c->custom[$f->key] ?? '')];
            }));
    }

    public function importTemplate(): StreamedResponse
    {
        $fields = CustomField::of('client');

        return Csv::download('clients-template', ['name', 'email', 'phone', 'address', 'tax_id', 'industry', 'website', 'status', 'source', 'tags', 'contact_name', 'contact_position', 'contact_email', 'contact_phone', ...$fields->pluck('key')],
            [['Example Ltd', 'info@example.com', '+255 700 000 000', 'Dar es Salaam', '', 'Education', 'https://example.com', 'active', 'referral', 'school, dar', 'Asha Juma', 'Head teacher', 'asha@example.com', '+255 711 111 111', ...$fields->map(fn () => '')]]);
    }

    /** Adds every line, or none when one of them is wrong. A client that is there already only gets what is missing. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120'], 'update' => ['boolean']]);
        $keys = CustomField::of('client')->pluck('key');
        $rows = array_map(function ($row) use ($keys) {
            foreach ($keys as $k) {
                if (array_key_exists($k, $row)) {
                    $row["custom_{$k}"] = $row[$k];
                }
            }

            return [...$row, 'status' => Str::lower($row['status'] ?? '') ?: 'active', 'source' => Str::lower($row['source'] ?? '') ?: null];
        }, Csv::read($request->file('file'), ['name'], 2000));
        $rules = [...array_diff_key($this->rules(), ['owner_id' => 1, 'notes' => 1]), ...CustomField::formRules('client', false), 'tags' => ['nullable', 'string', 'max:500'], 'contact_name' => ['nullable', 'string', 'max:255'], 'contact_position' => ['nullable', 'string', 'max:255'], 'contact_email' => ['nullable', 'email', 'max:255'], 'contact_phone' => ['nullable', 'string', 'max:40']];

        foreach ($rows as $n => $row) {
            $check = validator($row, $rules);

            if ($check->fails()) {
                throw ValidationException::withMessages(['file' => 'Line '.($n + 2).': '.$check->errors()->first()]);
            }
        }

        [$added, $known] = DB::transaction(function () use ($rows, $rules, $request) {
            [$added, $known] = [0, 0];

            foreach ($rows as $row) {
                $row = array_intersect_key($row, $rules);
                $person = ['name' => $row['contact_name'] ?? null, 'position' => $row['contact_position'] ?? null, 'email' => $row['contact_email'] ?? null, 'phone' => $row['contact_phone'] ?? null];
                $tags = explode(',', $row['tags'] ?? '');
                $data = CustomField::gather('client', array_diff_key($row, array_flip(['tags', 'contact_name', 'contact_position', 'contact_email', 'contact_phone'])));
                $client = Client::when($data['email'] ?? null, fn ($q, $e) => $q->where('email', $e)->orWhere('name', $data['name']), fn ($q) => $q->where('name', $data['name']))->first();

                if ($client) {
                    $known++;

                    if (! $request->boolean('update')) {
                        continue;
                    }

                    $client->update([...array_filter($data, fn ($v, $k) => filled($v) && blank($client->{$k}), ARRAY_FILTER_USE_BOTH), 'custom' => [...($data['custom'] ?? []), ...($client->custom ?? [])] ?: null]);
                } else {
                    $added++;
                    $client = Client::create([...$data, 'owner_id' => $request->user()->id]);
                    $client->record('imported the client');
                }

                $client->addTags($tags);

                if ($person['name'] && $client->contacts()->where(fn ($q) => $person['email'] ? $q->where('email', $person['email']) : $q->where('name', $person['name']))->doesntExist()) {
                    $client->contacts()->create([...$person, 'is_primary' => $client->contacts()->doesntExist()]);
                }
            }

            return [$added, $known];
        });

        return $this->done("{$added} clients added".($known ? ", {$known} were there already" : '').'.');
    }

    public function destroyContact(Contact $contact): RedirectResponse
    {
        $contact->delete();

        return $this->done('Contact removed.');
    }

    private function clientData(Request $request, ?Client $client = null): array
    {
        return CustomField::gather('client', $request->validate([...$this->rules(), ...CustomField::formRules('client')]), $client?->custom);
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(Client::STATUSES)], 'industry' => ['nullable', 'string', 'max:255'], 'website' => ['nullable', 'url:http,https', 'max:255'], 'owner_id' => ['nullable', $this->activeUser()], 'source' => ['nullable', Rule::in(Lead::SOURCES)],
        ];
    }
}
