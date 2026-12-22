<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Concerns\PricesLines;
use App\Http\Controllers\Controller;
use App\Mail\QuotationMail;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\PriceItem;
use App\Models\Quotation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\SalesService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class QuotationController extends Controller
{
    use PricesLines;

    private const FILTERS = ['draft', 'sent', 'expired', 'accepted', 'declined', 'replaced'];

    public function index(Request $request): Response
    {
        $filter = $request->validate(['status' => ['nullable', Rule::in(self::FILTERS)], 'search' => ['nullable', 'string', 'max:100']]);
        $status = $filter['status'] ?? null;
        $search = $filter['search'] ?? null;

        return Inertia::render('office/quotations/index', [
            'quotations' => Quotation::with('creator:id,name')
                ->when($status, fn ($q) => match ($status) {
                    'expired' => $q->where('status', 'sent')->whereDate('valid_until', '<', today()),
                    'sent' => $q->where('status', 'sent')->whereDate('valid_until', '>=', today()),
                    default => $q->where('status', $status),
                })
                ->when($search, fn ($q) => $q->where(fn ($o) => $o->where('number', 'like', "%{$search}%")->orWhere('to_name', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%")))
                ->latest('id')->paginate(30)->withQueryString()->through($this->summary(...)),
            'statuses' => self::FILTERS, 'status' => $status, 'search' => $search,
        ]);
    }

    public function create(Request $request): Response
    {
        $request->validate(['lead' => ['nullable', 'integer'], 'client' => ['nullable', 'integer']]);

        return $this->form(null, ['lead_id' => $request->integer('lead') ?: null, 'client_id' => $request->integer('client') ?: null]);
    }

    public function edit(Quotation $quotation): Response
    {
        $this->onlyDraft($quotation);

        return $this->form($quotation->load('items'));
    }

    public function show(Request $request, Quotation $quotation): Response
    {
        $quotation->load('items', 'lead:id,name,organization,status', 'client:id,name', 'project:id,name', 'creator:id,name', 'revisedFrom:id,number', 'invoices.payments');

        return Inertia::render('office/quotations/show', [
            'quotation' => [...$quotation->makeHidden('invoices')->toArray(), ...$this->summary($quotation), 'link' => $quotation->status === 'draft' ? null : $quotation->publicUrl(), 'uninvoiced' => $quotation->uninvoiced(), 'net' => $quotation->subtotal - $quotation->discount],
            'invoices' => $quotation->invoices->map(fn ($i) => [...$i->only('id', 'number', 'currency', 'total'), 'display_status' => $i->displayStatus()]),
            'activities' => $quotation->activities()->with('user:id,name')->latest('id')->get(),
            'newer' => Quotation::where('revised_from_id', $quotation->id)->latest('id')->first(['id', 'number', 'status']),
            'canProject' => $request->user()->can('projects.create'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $items] = $this->validated($request);
        $quotation = DB::transaction(function () use ($data, $items, $request) {
            $quotation = Quotation::create([...$data, 'number' => Quotation::nextNumber(), 'status' => 'draft', 'created_by' => $request->user()->id, 'token' => Str::random(48)]);
            $quotation->items()->createMany($items);
            $quotation->record('created the quotation');

            return $quotation;
        }, 3);

        return $this->done('Quotation created.', "/office/quotations/{$quotation->id}");
    }

    public function update(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->onlyDraft($quotation);
        [$data, $items] = $this->validated($request);
        DB::transaction(function () use ($quotation, $data, $items) {
            $quotation->update($data);
            $quotation->items()->delete();
            $quotation->items()->createMany($items);
            $quotation->record('changed the quotation');
        });

        return $this->done('Quotation updated.', "/office/quotations/{$quotation->id}");
    }

    public function destroy(Quotation $quotation): RedirectResponse
    {
        $this->onlyDraft($quotation);
        DB::transaction(function () use ($quotation) {
            $quotation->activities()->delete();
            $quotation->delete();
        });

        return $this->done('Draft deleted.', '/office/quotations');
    }

    /** For quotations handed over in another way than the email of the office. */
    public function send(Quotation $quotation): RedirectResponse
    {
        $this->onlyDraft($quotation);
        $this->release($quotation);

        return $this->done('Marked as sent. Copy the link for the client.');
    }

    public function email(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:255'], 'message' => ['nullable', 'string', 'max:3000']]);
        abort_unless(in_array($quotation->status, ['draft', 'sent'], true), 422, 'This quotation is closed.');

        if ($quotation->displayStatus() === 'expired' || $quotation->valid_until->endOfDay()->isPast()) {
            throw ValidationException::withMessages(['to' => 'This quotation is no longer valid. Make a new version with a later date.']);
        }

        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['to' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        try {
            Mail::to($data['to'])->send(new QuotationMail($quotation, $data['message'] ?? null, self::pdfOf($quotation)->output()));
        } catch (TransportExceptionInterface $e) {
            report($e);

            throw ValidationException::withMessages(['to' => 'The email could not be sent. Check the mail settings and try again.']);
        }

        $quotation->record("emailed it to {$data['to']}");

        if ($quotation->status === 'draft') {
            $this->release($quotation);
        }

        return $this->done("Quotation sent to {$data['to']}.");
    }

    /** What the client said by phone, email or on paper. */
    public function decide(Request $request, Quotation $quotation, SalesService $sales): RedirectResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean'], 'name' => ['required', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:1000']]);
        $sales->decide($quotation, (bool) $data['accept'], ['decided_name' => $data['name'], 'decision_note' => $data['note'] ?? null]);

        return $this->done('Answer saved.');
    }

    /** A new version to change. The old one stays open until this one is sent. */
    public function revise(Request $request, Quotation $quotation): RedirectResponse
    {
        $copy = DB::transaction(function () use ($quotation, $request) {
            $locked = Quotation::with('items')->lockForUpdate()->findOrFail($quotation->id);
            abort_unless(in_array($locked->status, ['sent', 'declined'], true), 422, 'This quotation cannot be changed.');

            if (Quotation::where('revised_from_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['quotation' => 'There is a newer version already.']);
            }

            $copy = $locked->replicate(['viewed_at', 'sent_at', 'decided_at', 'decided_name', 'decision_note', 'strokes', 'decided_ip', 'project_id'])->fill([
                'revision' => $locked->revision + 1, 'number' => preg_replace('/-R\d+$/', '', $locked->number).'-R'.($locked->revision + 1), 'revised_from_id' => $locked->id, 'status' => 'draft',
                'token' => Str::random(48), 'created_by' => $request->user()->id, 'issued_on' => today(), 'valid_until' => today()->addDays(30),
            ]);
            $copy->save();
            $copy->items()->createMany($locked->items->map->only('description', 'quantity', 'unit_price')->all());
            $copy->record("made this version from {$locked->number}");

            return $copy;
        });

        return $this->done('New version ready to change.', "/office/quotations/{$copy->id}/edit");
    }

    /** A draft invoice for all of it, or for a part such as a deposit. Finance sends it. */
    public function invoice(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate(['percent' => ['required', 'numeric', 'min:0.01', 'max:100'], 'due_on' => ['required', 'date', 'after_or_equal:today']]);
        $invoice = DB::transaction(function () use ($quotation, $data) {
            $locked = Quotation::with('items')->lockForUpdate()->findOrFail($quotation->id);

            if ($locked->status !== 'accepted' || ! $locked->client_id) {
                throw ValidationException::withMessages(['percent' => 'Only accepted quotations can be invoiced.']);
            }

            $net = $locked->subtotal - $locked->discount;
            $left = $locked->uninvoiced();
            $part = (int) round($net * $data['percent'] / 100);

            // Rounding of earlier parts may leave one shilling more or less.
            if ($left <= 0 || $part > $left + 1) {
                throw ValidationException::withMessages(['percent' => 'That is more than what is left to invoice.']);
            }

            $whole = $part === $net && $left === $net;
            $part = min($part, $left);
            $invoice = Invoice::create([
                ...($whole ? self::totals($locked->subtotal, $locked->discount_basis_points, $locked->tax_basis_points) : self::totals($part, 0, $locked->tax_basis_points)),
                'number' => Invoice::nextNumber(), 'status' => 'draft', 'client_id' => $locked->client_id, 'project_id' => $locked->project_id, 'quotation_id' => $locked->id,
                'issued_on' => today(), 'due_on' => $data['due_on'], 'currency' => $locked->currency,
            ]);
            $invoice->items()->createMany($whole ? $locked->items->map->only('description', 'quantity', 'unit_price')->all()
                : [['description' => mb_substr((float) $data['percent'].'% of '.$locked->number.': '.$locked->title, 0, 255), 'quantity' => 1, 'unit_price' => $part]]);
            $locked->record("invoiced {$invoice->number}");

            return $invoice;
        }, 3);

        if ($request->user()->can('finance.manage')) {
            return $this->done('Draft invoice created.', "/office/invoices/{$invoice->id}");
        }

        Notification::send(User::active()->permission('finance.manage')->get(), new OfficeNotification('Invoice ready to check', "{$invoice->number}, {$quotation->to_name}", "/office/invoices/{$invoice->id}", mail: true));

        return $this->done('Draft invoice created. Finance has been asked to check and send it.');
    }

    public function pdf(Quotation $quotation): \Illuminate\Http\Response
    {
        return self::pdfOf($quotation)->download("{$quotation->number}.pdf");
    }

    public static function pdfOf(Quotation $quotation): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.quotation', ['quotation' => $quotation->load('items', 'client', 'creator:id,name,email,phone'), 'company' => Setting::company()]);
    }

    private function release(Quotation $quotation): void
    {
        DB::transaction(function () use ($quotation) {
            $quotation->update(['status' => 'sent', 'sent_at' => now()]);
            $quotation->record('sent the quotation');
            Quotation::whereKey($quotation->revised_from_id)->where('status', 'sent')->update(['status' => 'replaced']);
            $lead = $quotation->lead()->first();

            if ($lead && in_array($lead->status, ['new', 'contacted', 'qualified'], true)) {
                $lead->update(['status' => 'proposal']);
                $lead->record('moved it to proposal');
            }
        });
    }

    private function onlyDraft(Quotation $quotation): void
    {
        abort_unless($quotation->status === 'draft', 403, 'Only drafts can be changed.');
    }

    private function form(?Quotation $quotation, array $for = []): Response
    {
        return Inertia::render('office/quotations/form', [
            'quotation' => $quotation, 'for' => $for,
            'leads' => Lead::open()->when($quotation?->lead_id, fn ($q, $id) => $q->orWhere('id', $id))->latest('id')->get(['id', 'name', 'organization', 'email', 'service', 'client_id']),
            'clients' => Client::orderBy('name')->get(['id', 'name', 'email']),
            'currencies' => config('office.currencies'),
            'prices' => PriceItem::where('active', true)->orderBy('name')->get(['id', 'name', 'description', 'unit_price', 'currency']),
            'terms' => $quotation ? null : Quotation::whereNotNull('terms')->latest('id')->value('terms'),
        ]);
    }

    private function summary(Quotation $q): array
    {
        return [
            ...$q->only('id', 'number', 'title', 'to_name', 'currency', 'total', 'creator', 'viewed_at'), 'issued_on' => $q->issued_on->toDateString(), 'valid_until' => $q->valid_until->toDateString(),
            'display_status' => $q->displayStatus(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'lead_id' => ['nullable', 'required_without:client_id', 'exists:leads,id'], 'client_id' => ['nullable', 'exists:clients,id'],
            'title' => ['required', 'string', 'max:255'], 'issued_on' => ['required', 'date'], 'valid_until' => ['required', 'date', 'after_or_equal:issued_on'],
            'intro' => ['nullable', 'string', 'max:5000'], 'terms' => ['nullable', 'string', 'max:5000'], ...$this->lineRules(),
        ], ['lead_id.required_without' => 'Choose a lead or a client.']);
        $lead = isset($data['lead_id']) ? Lead::find($data['lead_id']) : null;
        $data['client_id'] ??= $lead?->client_id;
        $to = $data['client_id'] ? Client::find($data['client_id']) : null;
        [$data, $items] = $this->priced($data);

        return [[...$data, 'to_name' => $to->name ?? $lead->title(), 'to_email' => $to->email ?? $lead?->email], $items];
    }
}
