<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Notifications\OfficeNotification;
use App\Rules\SignatureRule;
use App\Services\ContractService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** What the client sees after opening the secret link of a contract. */
class ContractController extends Controller
{
    public function __construct(private ContractService $contracts) {}

    public function show(Request $request, string $token): Response
    {
        $contract = $this->find($token);

        // Only the first visit from outside the office counts as read.
        if (! $request->user() && Contract::whereKey($contract->id)->whereNull('viewed_at')->update(['viewed_at' => now()])) {
            Notification::send($this->contracts->team($contract), new OfficeNotification('Contract opened by the client', "{$contract->number}, {$contract->client->name}", $contract->approvalUrl()));
        }

        $gone = $contract->status === 'withdrawn';

        return Inertia::render('site/contract', [
            'contract' => [
                ...$contract->only('number', 'title', 'decided_name', 'decided_at'), 'client' => $contract->client->name, 'status' => $contract->status === 'active' ? 'signed' : $contract->displayStatus(),
                ...($gone ? [] : [
                    ...$contract->only('type', 'currency', 'value'), 'text' => $contract->text(), 'starts_on' => $contract->starts_on->toDateString(), 'ends_on' => $contract->ends_on?->toDateString(),
                    'answer_by' => $contract->answer_by?->toDateString(), 'approver' => $contract->approvals()->where('decision', 'approved')->latest('id')->first()?->decider->name,
                ]),
            ],
            'token' => $token,
        ])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store']);
    }

    public function pdf(string $token): \Illuminate\Http\Response
    {
        $contract = $this->find($token);
        abort_if($contract->status === 'withdrawn', 404);

        return ContractService::pdf($contract)->download("{$contract->number}.pdf");
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'position' => ['required', 'string', 'max:255'], 'authorized' => ['accepted'], 'signature' => ['required', new SignatureRule((string) $request->input('name'))],
        ], ['authorized.accepted' => 'Confirm that you may sign for the client.']);
        $this->contracts->answer($this->find($token), true, ['decided_name' => $data['name'], 'decided_position' => $data['position'], 'strokes' => SignatureRule::strokes($data['signature']), 'decided_ip' => $request->ip()]);

        return $this->done('Thank you. The contract is signed.');
    }

    public function decline(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->contracts->answer($this->find($token), false, ['decided_name' => $data['name'], 'decision_note' => $data['note'] ?? null, 'decided_ip' => $request->ip()]);

        return $this->done('Thank you. We have received your answer.');
    }

    /** Only contracts that were sent; those still prepared in the office stay hidden. */
    private function find(string $token): Contract
    {
        return Contract::with('client')->where('token', $token)->whereNotNull('sent_at')->firstOrFail();
    }
}
