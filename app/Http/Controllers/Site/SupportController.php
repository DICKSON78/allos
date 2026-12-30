<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\AttachmentController;
use App\Models\Attachment;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\SupportMailbox;
use App\Services\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Answer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Where clients ask for help, and the secret page of one request. */
class SupportController extends Controller
{
    public function __construct(private TicketService $tickets) {}

    public function form(): Response
    {
        return Inertia::render('site/support', ['kinds' => Ticket::KINDS, 'accept' => $this->accept()])
            ->withViewData(['title' => 'Support', 'description' => 'Tell the Allos team about a problem with your system, ask a question or request a change. You get a number and can follow every step.']);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'organization' => ['nullable', 'string', 'max:255'],
            'kind' => ['required', Rule::in(Ticket::KINDS)], 'subject' => ['required', 'string', 'max:200'], 'message' => ['required', 'string', 'max:10000'], ...$this->files(),
        ]);

        // "website" is hidden from people; only bots fill it in. They get the same answer.
        if ($request->filled('website')) {
            Inertia::flash('ticket', ['number' => Ticket::PREFIX.'-'.now()->year.'-'.random_int(1000, 9999), 'link' => null]);

            return back();
        }

        $email = Str::lower($data['email']);

        // Every request costs an email to this address, which may not belong to the sender.
        if (! RateLimiter::attempt('support|'.sha1($email), 10, fn () => true, 86400)) {
            throw ValidationException::withMessages(['email' => 'There were many requests from this address today. Please answer one of them, or call us.']);
        }

        $body = $data['message'];
        unset($data['message'], $data['files']);
        $ticket = $this->tickets->open([...$data, 'email' => $email, 'channel' => 'website'], $body, $request->file('files') ?? []);
        // The secret link goes to the address itself. Without email there is only this moment to give it.
        Inertia::flash('ticket', ['number' => $ticket->number, 'link' => Setting::canSendMail() ? null : $ticket->publicUrl()]);

        return back();
    }

    public function show(Request $request, string $token): Answer
    {
        $ticket = $this->find($token);

        if ($ticket->merged_into_id) {
            return redirect($ticket->mergedInto->publicUrl());
        }

        if (! $request->user()) {
            $ticket->messages()->where('from_client', false)->where('internal', false)->whereNull('read_at')->update(['read_at' => now()]);
        }

        return Inertia::render('site/ticket', [
            'token' => $token, 'accept' => $this->accept(),
            'ticket' => [
                ...$ticket->only('number', 'subject', 'name', 'kind', 'rating'), 'status' => ['new' => 'received', 'open' => 'in_progress', 'waiting' => 'waiting_for_you'][$ticket->status] ?? $ticket->status,
                'created_at' => $ticket->created_at->toIso8601String(), 'resolved_at' => $ticket->resolved_at?->toIso8601String(),
            ],
            // Notes of the office are left out here, not on the page.
            'messages' => $ticket->messages()->where('internal', false)->with('user:id,name', 'attachments')->orderBy('id')->get()->map(fn ($m) => [
                ...$m->only('id', 'from_client', 'body'), 'name' => $m->from_client ? $m->name : ($m->user?->name ?? 'Allos'), 'created_at' => $m->created_at->toIso8601String(), 'files' => $m->attachments->map->only('id', 'name')->values(),
            ]),
        ])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store']);
    }

    public function reply(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:10000'], ...$this->files()]);
        $this->tickets->answered($this->find($token, true), $data['body'], $request->file('files') ?? []);

        return $this->done('Thank you. We have received your message.');
    }

    public function solved(string $token): RedirectResponse
    {
        $this->tickets->solved($this->find($token, true));

        return $this->done('Great. Thank you for telling us.');
    }

    public function rate(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->tickets->rate($this->find($token, true), $data['rating'], $data['note'] ?? null);

        return $this->done('Thank you for your answer.');
    }

    public function file(Request $request, string $token, int $file): StreamedResponse
    {
        $attachment = Attachment::where('attachable_type', TicketMessage::class)->whereIn('attachable_id', $this->find($token)->messages()->where('internal', false)->select('id'))->findOrFail($file);

        return AttachmentController::stream($request, $attachment);
    }

    private function find(string $token, bool $write = false): Ticket
    {
        $ticket = Ticket::with('mergedInto')->where('token', $token)->where('status', '!=', 'spam')->firstOrFail();

        return $write && $ticket->mergedInto ? $ticket->mergedInto : $ticket;
    }

    private function files(): array
    {
        return ['files' => ['nullable', 'array', 'max:5'], 'files.*' => SupportMailbox::fileRules()];
    }

    private function accept(): string
    {
        return '.'.str_replace(',', ',.', config('office.support.files'));
    }
}
