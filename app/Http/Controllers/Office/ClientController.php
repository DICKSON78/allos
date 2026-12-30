<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contact;
use App\Models\SalesActivity;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Clients and the people who work there. */
class ClientController extends Controller
{
    public function clients(): Response
    {
        return Inertia::render('office/clients/index', [
            'clients' => Client::with('owner:id,name')->withCount('projects', 'contacts')->withMax(['salesActivities as last_contact' => fn ($q) => $q->whereNotNull('done_at')], 'done_at')->orderBy('name')->get(),
            'users' => User::options(),
        ]);
    }

    public function client(Request $request, Client $client): Response
    {
        return Inertia::render('office/clients/show', [
            'client' => $client->load(['owner:id,name', 'contacts', 'attachments.user:id,name', 'projects' => fn ($q) => $q->visibleTo($request->user())]),
            'canDelete' => $client->projects()->doesntExist() && $client->contracts()->doesntExist() && $client->tickets()->doesntExist() && $client->invoices()->doesntExist() && $client->quotations()->doesntExist() && $client->recurringInvoices()->doesntExist(),
            'activities' => $client->salesActivities()->orWhereIn('lead_id', $client->leads()->select('id'))->with('owner:id,name')->orderByRaw('done_at IS NOT NULL')->orderBy('due_at')->orderByDesc('done_at')->limit(100)->get(),
            'quotations' => $client->quotations()->latest('id')->get()->map(fn ($q) => [...$q->only('id', 'number', 'title', 'currency', 'total'), 'issued_on' => $q->issued_on->toDateString(), 'display_status' => $q->displayStatus()]),
            'contracts' => $request->user()->can('contracts.view') ? $client->contracts()->with('client:id,name', 'owner:id,name')->latest('id')->get()->map(ContractController::row(...)) : null,
            'tickets' => TicketController::panel($client->tickets(), $request->user()),
            'types' => SalesActivity::TYPES, 'users' => User::options(),
            'invoices' => $request->user()->can('finance.manage')
                ? $client->invoices()->latest('id')->get()->map(fn ($i) => [...$i->only('id', 'number', 'currency', 'total'), 'display_status' => $i->displayStatus()]) : [],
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
        abort_if($client->projects()->exists() || $client->contracts()->exists() || $client->tickets()->exists() || $client->invoices()->exists() || $client->quotations()->exists() || $client->recurringInvoices()->exists(), 422, 'A client with projects, contracts, tickets, quotations or invoices cannot be deleted.');
        DB::transaction(function () use ($client) {
            AttachmentController::purge($client);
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

    private function clientData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(Client::STATUSES)], 'industry' => ['nullable', 'string', 'max:255'], 'website' => ['nullable', 'url:http,https', 'max:255'], 'owner_id' => ['nullable', $this->activeUser()],
        ]);
    }
}
