<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CrmController extends Controller
{
    public function leads(): Response
    {
        return Inertia::render('office/leads', [
            'leads' => Lead::with(['owner:id,name', 'client:id,name', 'activities' => fn ($q) => $q->with('user:id,name')->latest('id')])->latest('id')->limit(500)->get(),
            'statuses' => Lead::STATUSES, 'users' => User::options(),
        ]);
    }

    public function storeLead(Request $request): RedirectResponse
    {
        Lead::create([...$this->lead($request), 'source' => 'manual']);

        return $this->done('Lead added.');
    }

    public function updateLead(Request $request, Lead $lead): RedirectResponse
    {
        $lead->update($this->lead($request));

        return $this->done('Lead updated.');
    }

    public function destroyLead(Lead $lead): RedirectResponse
    {
        $lead->activities()->delete();
        $lead->delete();

        return $this->done('Lead deleted.');
    }

    public function moveLead(Request $request, Lead $lead): RedirectResponse
    {
        $lead->update($request->validate(['status' => ['required', Rule::in(Lead::STATUSES)]]));
        $lead->record("moved it to {$lead->status}");

        return back();
    }

    /** What was said or agreed. Optionally sets the day of the next contact. */
    public function logLead(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255'], 'follow_up_on' => ['nullable', 'date']]);
        $lead->record($data['note']);
        $lead->update(['follow_up_on' => $data['follow_up_on'] ?? null]);

        return $this->done('Contact logged.');
    }

    public function convert(Lead $lead): RedirectResponse
    {
        $client = DB::transaction(function () use ($lead) {
            $lead = Lead::lockForUpdate()->findOrFail($lead->id);

            if ($lead->client_id) {
                return $lead->client;
            }

            $client = Client::create(['name' => $lead->organization ?: $lead->name, 'email' => $lead->email, 'phone' => $lead->phone]);
            $client->contacts()->create(['name' => $lead->name, 'email' => $lead->email, 'phone' => $lead->phone]);
            $lead->update(['client_id' => $client->id, 'status' => 'won']);

            return $client;
        });

        return $this->done('Lead converted to client.', "/office/clients/{$client->id}");
    }

    public function clients(): Response
    {
        return Inertia::render('office/clients/index', ['clients' => Client::withCount('projects', 'contacts')->orderBy('name')->get()]);
    }

    public function client(Request $request, Client $client): Response
    {
        return Inertia::render('office/clients/show', [
            'client' => $client->load(['contacts', 'projects' => fn ($q) => $q->visibleTo($request->user())]),
            'canDelete' => $client->projects()->doesntExist() && $client->invoices()->doesntExist(),
            'invoices' => $request->user()->can('finance.manage')
                ? $client->invoices()->with('payments')->latest('id')->get()->map(fn ($i) => [...$i->only('id', 'number', 'currency', 'total'), 'display_status' => $i->displayStatus()]) : [],
        ]);
    }

    public function storeClient(Request $request): RedirectResponse
    {
        $client = Client::create($this->clientData($request));

        return $this->done('Client added.', "/office/clients/{$client->id}");
    }

    public function updateClient(Request $request, Client $client): RedirectResponse
    {
        $client->update($this->clientData($request));

        return $this->done('Client updated.');
    }

    public function destroyClient(Client $client): RedirectResponse
    {
        abort_if($client->projects()->exists() || $client->invoices()->exists(), 422, 'A client with projects or invoices cannot be deleted.');
        $client->delete();

        return $this->done('Client deleted.', '/office/clients');
    }

    public function storeContact(Request $request, Client $client): RedirectResponse
    {
        $client->contacts()->create($this->contact($request));

        return $this->done('Contact added.');
    }

    public function updateContact(Request $request, Contact $contact): RedirectResponse
    {
        $contact->update($this->contact($request));

        return $this->done('Contact updated.');
    }

    private function contact(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'position' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
        ]);
    }

    public function destroyContact(Contact $contact): RedirectResponse
    {
        $contact->delete();

        return $this->done('Contact removed.');
    }

    private function lead(Request $request): array
    {
        $data = $request->validate([
            'value' => ['nullable'], 'follow_up_on' => ['nullable', 'date'],
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'organization' => ['nullable', 'string', 'max:255'], 'service' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(Lead::STATUSES)], 'owner_id' => ['nullable', $this->activeUser()],
        ]);

        return [...$data, 'value' => $this->money(($data['value'] ?? null) ?: 0, 'TZS', 'value', true)];
    }

    private function clientData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
