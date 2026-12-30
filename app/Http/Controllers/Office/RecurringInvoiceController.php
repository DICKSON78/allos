<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Concerns\PricesLines;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contract;
use App\Models\PriceItem;
use App\Models\Project;
use App\Models\RecurringInvoice;
use App\Models\Setting;
use App\Support\Repeats;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Plans for invoices that go out again and again, such as hosting and support. */
class RecurringInvoiceController extends Controller
{
    use PricesLines;

    public function index(): Response
    {
        return Inertia::render('office/finance/recurring', ['plans' => RecurringInvoice::with('client:id,name')->withCount('invoices')->orderByDesc('active')->orderBy('next_on')->get(), 'mail' => Setting::canSendMail()]);
    }

    public function create(Request $request): Response
    {
        $contract = $request->user()->can('contracts.view') ? Contract::running()->whereNull('recurring_invoice_id')->find($request->integer('contract')) : null;

        return $this->form(null, $contract);
    }

    public function edit(RecurringInvoice $plan): Response
    {
        return $this->form($plan);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $contract = $request->validate(['contract_id' => ['nullable', 'integer']])['contract_id'] ?? null;
        DB::transaction(function () use ($request, $data, $contract) {
            $plan = RecurringInvoice::create([...$data, 'created_by' => $request->user()->id, 'active' => true]);

            if ($contract && $request->user()->can('contracts.view')) {
                Contract::running()->whereKey($contract)->where('client_id', $plan->client_id)->whereNull('recurring_invoice_id')->firstOrFail()->update(['recurring_invoice_id' => $plan->id]);
            }
        });

        return $this->done('Plan saved. The invoices are made by themselves.', '/office/recurring-invoices');
    }

    public function update(Request $request, RecurringInvoice $plan): RedirectResponse
    {
        $plan->update($this->validated($request));

        return $this->done('Plan updated. Invoices made earlier stay as they are.', '/office/recurring-invoices');
    }

    public function toggle(RecurringInvoice $plan): RedirectResponse
    {
        // A plan that rested for a while goes on from its next date, without making the invoices it missed.
        $next = CarbonImmutable::instance($plan->next_on);

        while (! $plan->active && $next->lt(today())) {
            $next = Repeats::after($next, $plan->repeats, $plan->repeat_day);
        }

        abort_if(! $plan->active && $plan->ends_on && $next->gt($plan->ends_on), 422, 'This plan is past its last day. Change the last day first.');
        $plan->update(['active' => ! $plan->active, 'next_on' => $next]);

        return $this->done($plan->active ? 'The plan is running again.' : 'The plan is paused.');
    }

    public function destroy(RecurringInvoice $plan): RedirectResponse
    {
        $plan->delete();

        return $this->done('Plan deleted. Its invoices stay.');
    }

    private function form(?RecurringInvoice $plan, ?Contract $contract = null): Response
    {
        return Inertia::render('office/finance/recurring-form', [
            'plan' => $plan, 'contract' => $contract ? [...$contract->only('id', 'number', 'title', 'client_id', 'project_id', 'currency', 'value'), 'starts_on' => max($contract->starts_on->toDateString(), today()->toDateString()), 'ends_on' => $contract->renewal === 'automatic' ? null : $contract->ends_on?->toDateString()] : null,
            'clients' => Client::orderBy('name')->get(['id', 'name', 'email']), 'projects' => Project::where('is_template', false)->orderBy('name')->get(['id', 'name', 'client_id']),
            'currencies' => config('office.currencies'), 'repeats' => array_keys(Repeats::MONTHS),
            'prices' => PriceItem::where('active', true)->orderBy('name')->get(['id', 'name', 'description', 'unit_price', 'currency']),
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'client_id' => ['required', 'exists:clients,id'], 'project_id' => ['nullable', 'exists:projects,id'], 'title' => ['required', 'string', 'max:255'], 'repeats' => ['required', Rule::in(array_keys(Repeats::MONTHS))],
            'next_on' => ['required', 'date', 'after_or_equal:today'], 'ends_on' => ['nullable', 'date', 'after_or_equal:next_on'], 'due_days' => ['required', 'integer', 'between:0,365'], 'email' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:3000'], ...$this->lineRules(),
        ]);
        [$data, $items] = $this->priced($data);

        return [...$data, 'items' => $items, 'repeat_day' => CarbonImmutable::parse($data['next_on'])->day];
    }
}
