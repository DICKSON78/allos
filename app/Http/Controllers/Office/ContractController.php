<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\Setting;
use App\Models\SlaPolicy;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\ContractService;
use App\Support\Csv;
use App\Support\Money;
use App\Support\SupportHours;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Contracts with clients. Sales prepares them, a director approves and signs, and the client signs online or on paper. */
class ContractController extends Controller
{
    public function __construct(private ContractService $contracts) {}

    public function index(Request $request): Response
    {
        [$query, $filter] = $this->filtered($request);

        return Inertia::render('office/contracts/index', [
            'contracts' => $query->with('client:id,name', 'owner:id,name')->latest('id')->paginate(30)->withQueryString()->through(self::row(...)),
            'filter' => $filter, 'statuses' => Contract::FILTERS, 'types' => Contract::TYPES, 'clients' => Client::orderBy('name')->get(['id', 'name']),
            'stats' => [
                'active' => Contract::running()->count(), 'ending' => Contract::ending()->count(), 'waiting' => Contract::whereIn('status', ['pending', 'sent'])->count(),
                'value' => Contract::running()->selectRaw('currency, sum(value) as total')->groupBy('currency')->pluck('total', 'currency')->map(fn ($v) => (int) $v),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        return Csv::download('contracts', ['Number', 'Client', 'Title', 'Type', 'Status', 'First day', 'Last day', 'Renewal', 'Notice days', 'Currency', 'Value', 'Responsible'],
            $this->filtered($request)[0]->with('client:id,name', 'owner:id,name')->orderBy('id')->get()->map(fn (Contract $c) => [
                $c->number, $c->client->name, $c->title, $c->type, $c->displayStatus(), $c->starts_on->toDateString(), $c->ends_on?->toDateString(), $c->renewal, $c->notice_days, $c->currency, $c->value / 10 ** Money::decimals($c->currency), $c->owner?->name]));
    }

    public function create(Request $request): Response
    {
        $data = $request->validate(['client' => ['nullable', 'integer'], 'quotation' => ['nullable', 'integer']]);
        $start = ['client_id' => $data['client'] ?? null, 'owner_id' => $request->user()->id];

        if ($quotation = Quotation::where('status', 'accepted')->whereNotNull('client_id')->find($data['quotation'] ?? null)) {
            $start = [...$start, ...$quotation->only('client_id', 'project_id', 'title', 'currency'), 'quotation_id' => $quotation->id, 'value' => $quotation->subtotal - $quotation->discount];
        }

        return $this->form(null, $start);
    }

    public function edit(Contract $contract): Response
    {
        $this->onlyDraft($contract);

        return $this->form($contract);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $contract = DB::transaction(function () use ($data, $request) {
            $contract = Contract::create([...$data, 'number' => Contract::nextNumber(), 'token' => Str::random(48), 'status' => 'draft', 'user_id' => $request->user()->id]);
            $contract->record('prepared the contract');

            if ($request->hasFile('file')) {
                $contract->attach($request->file('file'), $request->user()->id);
            }

            return $contract;
        }, 3);

        return $this->done('Contract saved. Check it, then ask for approval.', $contract->approvalUrl());
    }

    public function update(Request $request, Contract $contract): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($contract, $data) {
            $locked = Contract::lockForUpdate()->findOrFail($contract->id);
            $this->onlyDraft($locked);
            $locked->update([...$data, 'status' => 'draft', 'final_body' => null]);
        });

        return $this->done('Contract updated.', $contract->approvalUrl());
    }

    public function show(Request $request, Contract $contract): Response
    {
        $contract->load('client:id,name,email,address', 'project:id,name', 'quotation:id,number', 'owner:id,name', 'user:id,name', 'slaPolicy:id,name', 'renewedFrom:id,number', 'plan:id,title,active,next_on,repeats', 'approvals.decider:id,name', 'approvalSteps', 'attachments.user:id,name');
        $renewal = $this->contracts->renewal($contract);

        return Inertia::render('office/contracts/show', [
            'contract' => [
                ...$contract->makeHidden('approvals', 'approvalSteps', 'body', 'final_body')->toArray(), 'text' => $contract->on_paper ? null : $contract->text(), 'display_status' => $contract->displayStatus(),
                'notice_day' => $contract->noticeDay()?->toDateString(), 'approvals' => $contract->approvals, 'approval_steps' => $contract->approvalSteps,
                'link' => $contract->status === 'sent' ? $contract->publicUrl() : null, 'renewal_contract' => $renewal?->only('id', 'number'),
            ],
            'activities' => $contract->activities()->with('user:id,name')->latest('id')->limit(100)->get(),
            'canMail' => Setting::canSendMail(),
            'hours' => $contract->included_minutes && $contract->status === 'active' ? array_slice(SupportHours::months($contract), 0, 12) : [],
            'tickets' => TicketController::panel($contract->tickets(), $request->user()),
            'seen' => ApprovalService::fingerprint($contract), 'users' => $request->user()->can('crm.manage') ? User::options() : [],
        ]);
    }

    public function destroy(Contract $contract): RedirectResponse
    {
        DB::transaction(function () use ($contract) {
            $locked = Contract::lockForUpdate()->findOrFail($contract->id);
            $this->onlyDraft($locked);
            AttachmentController::purge($locked);
            $locked->activities()->delete();
            $locked->delete();
        });

        return $this->done('Contract deleted.', '/office/contracts');
    }

    public function submit(Request $request, Contract $contract): RedirectResponse
    {
        $this->contracts->submit($contract, $request->user());

        return $this->done('Sent for approval.');
    }

    public function decide(Request $request, Contract $contract, ApprovalService $approvals): RedirectResponse
    {
        $approvals->decide($contract, $request);

        return $this->done('Decision saved.');
    }

    /** For contracts handed over in another way than the email of the office. */
    public function send(Contract $contract): RedirectResponse
    {
        $this->contracts->release($contract);

        return $this->done('The contract is open for the client. Copy the link.');
    }

    public function email(Request $request, Contract $contract): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:255'], 'message' => ['required', 'string', 'max:5000']]);
        abort_unless(in_array($contract->status, ['approved', 'sent'], true), 422, 'This contract cannot be sent.');
        $this->contracts->email($contract, $data['to'], $data['message']);

        return $this->done("Contract sent to {$data['to']}.");
    }

    /** What the client did outside the website. A signed paper needs its scan. */
    public function answer(Request $request, Contract $contract): RedirectResponse
    {
        $data = $request->validate([
            'accept' => ['required', 'boolean'], 'name' => ['required', 'string', 'max:255'], 'position' => ['nullable', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'required_if_accepted:accept', 'file', 'max:'.config('office.max_upload_kb')],
        ], ['file.required_if_accepted' => 'Add the scan of the signed contract.']);
        DB::transaction(function () use ($request, $contract, $data) {
            $this->contracts->answer($contract, (bool) $data['accept'], ['decided_name' => $data['name'], 'decided_position' => $data['position'] ?? null, 'decision_note' => $data['note'] ?? null]);

            if ($request->hasFile('file')) {
                $contract->attach($request->file('file'), $request->user()->id);
            }
        });

        return $this->done('Answer saved.');
    }

    public function extend(Request $request, Contract $contract): RedirectResponse
    {
        abort_unless($contract->status === 'sent', 422, 'This contract does not wait for the client.');
        $contract->update($request->validate(['answer_by' => ['required', 'date', 'after_or_equal:today']]));
        $contract->record('gave the client more time');

        return $this->done('Contract updated.');
    }

    public function reopen(Contract $contract): RedirectResponse
    {
        $this->contracts->reopen($contract);

        return $this->done('You can change the contract now. It needs approval again.');
    }

    public function withdraw(Request $request, Contract $contract): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($contract, $data) {
            $locked = Contract::lockForUpdate()->findOrFail($contract->id);
            abort_unless(in_array($locked->status, ['pending', 'approved', 'sent'], true), 422, 'This contract has changed in the meantime.');
            $locked->update(['status' => 'withdrawn', 'decision_note' => $data['note'] ?? null]);
            $locked->record('withdrew it');
        });

        return $this->done('Contract withdrawn.');
    }

    public function renew(Request $request, Contract $contract): RedirectResponse
    {
        return $this->done('Renewal prepared. Check the dates and the price.', $this->contracts->renew($contract, $request->user())->approvalUrl());
    }

    public function terminate(Request $request, Contract $contract): RedirectResponse
    {
        $data = $request->validate(['ends_on' => ['required', 'date'], 'reason' => ['required', 'string', 'max:1000'], 'stop_invoices' => ['boolean']]);
        $this->contracts->terminate($contract, $data['ends_on'], $data['reason'], (bool) ($data['stop_invoices'] ?? false));

        return $this->done('The end of the contract is saved.');
    }

    /** Whoever answers for a contract may change at any time. */
    public function assign(Request $request, Contract $contract): RedirectResponse
    {
        $contract->update($request->validate(['owner_id' => ['nullable', $this->activeUser()]]));

        return $this->done('Contract updated.');
    }

    public function pdf(Contract $contract): \Illuminate\Http\Response
    {
        abort_if($contract->on_paper, 404);

        return ContractService::pdf($contract)->download("{$contract->number}.pdf");
    }

    public function attach(Request $request, Contract $contract): RedirectResponse
    {
        $contract->attach($request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]])['file'], $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(Contract $contract, int $file): RedirectResponse
    {
        // The scan of a signed paper is the contract itself.
        abort_unless(in_array($contract->status, ['draft', 'rejected'], true), 422, 'Files stay once approval was asked for.');
        AttachmentController::remove($contract->attachments()->findOrFail($file));

        return $this->done('File removed.');
    }

    public function templates(): Response
    {
        return Inertia::render('office/contracts/templates', ['templates' => ContractTemplate::orderBy('name')->get(), 'types' => Contract::TYPES]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        ContractTemplate::create($this->template($request));

        return $this->done('Template added.');
    }

    public function updateTemplate(Request $request, ContractTemplate $template): RedirectResponse
    {
        $template->update($this->template($request));

        return $this->done('Template saved. Contracts made earlier stay as they are.');
    }

    public function destroyTemplate(ContractTemplate $template): RedirectResponse
    {
        $template->delete();

        return $this->done('Template deleted.');
    }

    /** @return array<string, mixed> for lists here and on the page of the client */
    public static function row(Contract $c): array
    {
        return [
            ...$c->only('id', 'number', 'title', 'type', 'currency', 'value', 'renewal'), 'client' => $c->client?->only('id', 'name'), 'owner' => $c->owner?->only('id', 'name'),
            'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on?->toDateString(), 'display_status' => $c->displayStatus(),
        ];
    }

    private function template(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:255'], 'type' => ['required', Rule::in(Contract::TYPES)], 'body' => ['required', 'string', 'max:60000'], 'reviewed' => ['boolean']]);
    }

    private function filtered(Request $request): array
    {
        $filter = $request->validate(['status' => ['nullable', Rule::in(Contract::FILTERS)], 'type' => ['nullable', Rule::in(Contract::TYPES)], 'client' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:100']]);
        $filter = [...['status' => null, 'type' => null, 'client' => null, 'search' => null], ...$filter];
        $like = '%'.addcslashes((string) $filter['search'], '%_\\').'%';
        $query = Contract::query()->when($filter['status'], fn ($q, $s) => $q->ofStatus($s))->when($filter['type'], fn ($q, $t) => $q->where('type', $t))->when($filter['client'], fn ($q, $c) => $q->where('client_id', $c))
            ->when($filter['search'], fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', $like)->orWhere('title', 'like', $like)->orWhereHas('client', fn ($q) => $q->where('name', 'like', $like))));

        return [$query, $filter];
    }

    private function onlyDraft(Contract $contract): void
    {
        abort_unless(in_array($contract->status, ['draft', 'rejected'], true), 422, 'Only a draft can be changed. Open it again first.');
    }

    private function form(?Contract $contract, array $start = []): Response
    {
        return Inertia::render('office/contracts/form', [
            'contract' => $contract ? [...$contract->only('id', 'number'), ...$this->values($contract)] : null, 'start' => $start,
            'clients' => Client::orderBy('name')->get(['id', 'name']), 'projects' => Project::where('is_template', false)->orderBy('name')->get(['id', 'name', 'client_id']),
            'users' => User::options(), 'types' => Contract::TYPES, 'renewals' => Contract::RENEWALS, 'currencies' => config('office.currencies'), 'templates' => ContractTemplate::orderBy('name')->get(), 'policies' => SlaPolicy::orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function values(Contract $c): array
    {
        return [
            ...$c->only('client_id', 'project_id', 'quotation_id', 'owner_id', 'type', 'title', 'body', 'on_paper', 'currency', 'value', 'notice_days', 'renewal', 'renewal_months', 'carry_over', 'extra_rate', 'sla_policy_id'),
            'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on?->toDateString(), 'included_hours' => $c->included_minutes / 60,
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'client_id' => ['required', 'exists:clients,id'], 'project_id' => ['nullable', Rule::exists('projects', 'id')->where('client_id', $request->input('client_id'))], 'quotation_id' => ['nullable', Rule::exists('quotations', 'id')->where('client_id', $request->input('client_id'))],
            'owner_id' => ['nullable', $this->activeUser()], 'type' => ['required', Rule::in(Contract::TYPES)], 'title' => ['required', 'string', 'max:255'], 'on_paper' => ['boolean'], 'body' => ['nullable', 'string', 'max:60000'],
            'currency' => ['required', Rule::in(config('office.currencies'))], 'value' => ['nullable'], 'starts_on' => ['required', 'date'], 'ends_on' => ['nullable', 'required_if:renewal,automatic', 'date', 'after_or_equal:starts_on'],
            'notice_days' => ['required', 'integer', 'between:0,365'], 'renewal' => ['required', Rule::in(Contract::RENEWALS)], 'renewal_months' => ['nullable', 'required_if:renewal,automatic', 'integer', 'between:1,120'],
            'included_hours' => ['nullable', 'numeric', 'between:0,1000'], 'carry_over' => ['boolean'], 'extra_rate' => ['nullable'], 'sla_policy_id' => ['nullable', 'exists:sla_policies,id'], 'file' => ['nullable', 'file', 'max:'.config('office.max_upload_kb')],
        ], ['ends_on.required_if' => 'A contract that renews by itself needs a last day.', 'renewal_months.required_if' => 'For how many months does it renew?']);

        if ($data['renewal'] === 'automatic' && $data['notice_days'] > $data['renewal_months'] * 28) {
            throw ValidationException::withMessages(['notice_days' => 'The notice has to be shorter than the time of one renewal.']);
        }

        $amount = fn (string $field) => blank($data[$field] ?? null) ? 0 : $this->money($data[$field], $data['currency'], $field, true);
        [$value, $rate, $minutes] = [$amount('value'), $amount('extra_rate'), (int) round((float) ($data['included_hours'] ?? 0) * 60)];
        unset($data['file'], $data['included_hours']);

        return [...$data, 'value' => $value, 'extra_rate' => $rate, 'included_minutes' => $minutes, 'renewal_months' => $data['renewal'] === 'none' ? null : ($data['renewal_months'] ?? null), 'on_paper' => (bool) ($data['on_paper'] ?? false), 'carry_over' => (bool) ($data['carry_over'] ?? false)];
    }
}
