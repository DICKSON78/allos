<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\CrmEmail;
use App\Models\CrmTemplate;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\MailAddress;
use App\Models\Sequence;
use App\Models\Setting;
use App\Services\CrmMailService;
use App\Support\MailText;
use App\Support\Segments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Emails with leads and clients, ready texts, and who does not want mailings. */
class CrmEmailController extends Controller
{
    public function index(Request $request): Response
    {
        $box = $request->validate(['box' => ['nullable', 'in:in,out,failed,no'], 'search' => ['nullable', 'string', 'max:100']])['box'] ?? 'in';
        $like = '%'.addcslashes((string) $request->input('search'), '%_\\').'%';
        $emails = CrmEmail::with('user:id,name', 'client:id,name', 'lead:id,name,organization')->withCount('attachments')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($o) => $o->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('subject', 'like', $like)))
            ->where('from_client', $box === 'in')->when($box === 'failed', fn ($q) => $q->where('status', 'failed'));

        return Inertia::render('office/crm/emails', [
            'box' => $box, 'search' => (string) $request->input('search'), 'unread' => CrmEmail::unread()->count(), 'failed' => CrmEmail::where('status', 'failed')->count(),
            'emails' => $box === 'no' ? null : $emails->latest('id')->paginate(30)->withQueryString()->through(self::row(...)),
            'out' => $box === 'no' ? MailAddress::out()->when($request->filled('search'), fn ($q) => $q->where('email', 'like', $like))->latest('out_at')->paginate(50, ['id', 'email', 'out_at', 'out_how'])->withQueryString() : null,
            'canMail' => Setting::canSendMail(), 'reads' => self::reads(),
        ]);
    }

    public function show(CrmEmail $email): Response
    {
        $all = CrmEmail::with('user:id,name', 'attachments')->where('token', $email->token)->orderBy('id')->get();
        CrmEmail::unread()->where('token', $email->token)->update(['read_at' => now()]);
        $last = $all->last();
        $last->load('lead:id,name,organization,status', 'client:id,name', 'deal:id,title');

        return Inertia::render('office/crm/email', [
            'emails' => $all->map(fn ($e) => [...self::row($e), 'body' => $e->body, 'error' => $e->error, 'attachments' => $e->attachments]), 'subject' => $all->first()->subject, 'last' => $last->id, 'to' => $last->only('name', 'email'),
            'lead' => $last->lead, 'client' => $last->client, 'deal' => $last->deal, 'out' => MailAddress::isOut($last->email), 'canMail' => Setting::canSendMail(), 'templates' => self::texts(), 'values' => $this->values($last, request()),
        ]);
    }

    public function write(Request $request, string $on, int $id, CrmMailService $mail): RedirectResponse
    {
        $about = (Segments::ON[$on] ?? abort(404))::findOrFail($id);
        $data = $this->validated($request);
        $mail->write($about, $data, $request->user(), $request->file('files') ?? []);

        return $this->done('Email sent.');
    }

    public function answer(Request $request, CrmEmail $email, CrmMailService $mail): RedirectResponse
    {
        $data = $this->validated($request, ['subject' => ['nullable']]);
        $first = CrmEmail::where('token', $email->token)->orderBy('id')->value('subject');
        $about = $email->deal ?? $email->client ?? $email->lead ?? abort(422, 'The person of this email is no longer here.');
        $mail->write($about, [...$data, 'subject' => Str::startsWith(Str::lower($first), 're:') ? $first : "Re: {$first}"], $request->user(), $request->file('files') ?? [], $email);

        return $this->done('Answer sent.');
    }

    public function again(Request $request, CrmEmail $email, CrmMailService $mail): RedirectResponse
    {
        $mail->again($email, $request->user());

        return $this->done('Email sent.');
    }

    public function unread(CrmEmail $email): RedirectResponse
    {
        abort_unless($email->from_client, 422);
        $email->update(['read_at' => null]);

        return $this->done('Marked as unread.', '/office/crm/emails');
    }

    /** Somebody said on the phone that they do not want mailings. */
    public function out(Request $request, CrmMailService $mail): RedirectResponse
    {
        $mail->out($request->validate(['email' => ['required', 'email', 'max:255']])['email'], 'office');

        return $this->done('This address gets no more mailings.');
    }

    public function back(Request $request): RedirectResponse
    {
        MailAddress::where('email', Str::lower($request->validate(['email' => ['required', 'email']])['email']))->update(['out_at' => null, 'out_how' => null]);

        return $this->done('This address gets mailings again.');
    }

    public function templates(): Response
    {
        return Inertia::render('office/crm/templates', ['templates' => self::texts(), 'fields' => MailText::FIELDS]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        CrmTemplate::create($this->template($request));

        return $this->done('Text saved.');
    }

    public function updateTemplate(Request $request, CrmTemplate $template): RedirectResponse
    {
        $template->update($this->template($request));

        return $this->done('Text saved.');
    }

    public function destroyTemplate(CrmTemplate $template): RedirectResponse
    {
        $template->delete();

        return $this->done('Text removed.');
    }

    /** @return array<string, mixed> what the page of a lead, client or deal needs to write emails */
    public static function panel(Lead|Client|Deal $on): array
    {
        $people = app(CrmMailService::class)->people($on);
        $emails = $on->emails()->with('user:id,name', 'client:id,name', 'lead:id,name,organization')->withCount('attachments')->latest('id')->limit(100)->get()->unique('token')->take(20)->map(self::row(...))->values();

        return ['mail' => [
            'emails' => $emails, 'people' => $people, 'canMail' => Setting::canSendMail(), 'templates' => self::texts(),
            'out' => $people && MailAddress::isOut($people[0]['email']),
            'values' => $on instanceof Lead ? MailText::valuesOf($on, auth()->user()) : MailText::values('', $on instanceof Deal ? $on->client->name : $on->name, null, auth()->user()),
            // Only people whose way is still open can be followed up by itself.
            ...($on instanceof Client ? [] : [
                'sequences' => Sequence::where('active', true)->has('steps')->orderBy('name')->get(['id', 'name']),
                'runs' => $on->runs()->with(['sequence' => fn ($q) => $q->withCount('steps')])->latest('id')->limit(5)->get()->map(fn ($r) => [...$r->only('id', 'status', 'reason', 'step', 'next_at'), 'name' => $r->sequence->name, 'steps' => $r->sequence->steps_count]),
            ]),
        ]];
    }

    private static function texts(): mixed
    {
        return CrmTemplate::orderBy('name')->get(['id', 'name', 'subject', 'body']);
    }

    /** Whether answers come back in here at all. */
    private static function reads(): bool
    {
        return Setting::crm()['sales_mailbox_on'] === '1' || Setting::support()['mailbox_on'] === '1';
    }

    /** @return array<string, mixed> */
    private static function row(CrmEmail $e): array
    {
        return [
            ...$e->only('id', 'from_client', 'name', 'email', 'subject', 'status'), 'text' => Str::limit(preg_replace('/\s+/u', ' ', $e->body), 140), 'at' => $e->created_at, 'by' => $e->user?->name,
            'unread' => $e->from_client && ! $e->read_at, 'automatic' => $e->sequence_run_id !== null, 'files' => (int) $e->attachments_count,
            'about' => $e->relationLoaded('client') ? ($e->client?->name ?? $e->lead?->title()) : null,
        ];
    }

    private function values(CrmEmail $e, Request $request): array
    {
        return MailText::values($e->name, $e->client?->name ?? $e->lead?->organization, null, $request->user());
    }

    private function validated(Request $request, array $over = []): array
    {
        $data = $request->validate([
            'contact_id' => ['nullable', 'integer'], 'subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000'],
            'files' => ['nullable', 'array', 'max:10'], 'files.*' => ['file', 'max:'.config('office.max_upload_kb')], ...$over,
        ]);

        if (collect($request->file('files'))->sum(fn ($f) => $f->getSize()) > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['files' => 'Files in an email may be 10 MB together. Share larger ones with a link.']);
        }

        MailText::check('subject', $data['subject'] ?? null);
        MailText::check('body', $data['body']);

        return $data;
    }

    private function template(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000']]);
        MailText::check('subject', $data['subject']);
        MailText::check('body', $data['body']);

        return $data;
    }
}
