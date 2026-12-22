<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\JobOffer;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Rules\SignatureRule;
use App\Services\RecruitmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** What the candidate sees after opening the secret link of a job offer. */
class OfferController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $offer = $this->find($token);

        // Only the first visit from outside the office counts as read.
        if (! $request->user() && JobOffer::whereKey($offer->id)->whereNull('viewed_at')->update(['viewed_at' => now()])) {
            User::active()->find($offer->user_id)?->notify(new OfficeNotification('Job offer opened by the candidate', "{$offer->number}, {$offer->application->name}", "/office/offers/{$offer->id}"));
        }

        $gone = $offer->status === 'withdrawn';

        return Inertia::render('site/offer', [
            'offer' => [
                ...$offer->only('number', 'job_title', 'decided_name', 'decided_at'), 'name' => $offer->application->name, 'status' => $offer->displayStatus(),
                // An offer that was taken back no longer shows what it was.
                ...($gone ? [] : [
                    ...$offer->only('contract_type', 'salary', 'probation_months', 'place', 'benefits', 'terms'), 'department' => $offer->department?->name,
                    'starts_on' => $offer->starts_on->toDateString(), 'ends_on' => $offer->ends_on?->toDateString(), 'valid_until' => $offer->valid_until->toDateString(),
                ]),
            ],
            'token' => $token,
        ])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store']);
    }

    public function pdf(string $token): \Illuminate\Http\Response
    {
        $offer = $this->find($token);
        abort_if($offer->status === 'withdrawn', 404);

        return RecruitmentService::pdf($offer)->download("{$offer->number}.pdf");
    }

    public function accept(Request $request, string $token, RecruitmentService $recruitment): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'signature' => ['required', new SignatureRule((string) $request->input('name'))]]);
        $recruitment->answer($this->find($token), true, ['decided_name' => $data['name'], 'strokes' => SignatureRule::strokes($data['signature']), 'decided_ip' => $request->ip()]);

        return $this->done('Thank you. The offer is accepted.');
    }

    public function decline(Request $request, string $token, RecruitmentService $recruitment): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:1000']]);
        $recruitment->answer($this->find($token), false, ['decided_name' => $data['name'], 'decision_note' => $data['note'] ?? null, 'decided_ip' => $request->ip()]);

        return $this->done('Thank you. We have received your answer.');
    }

    /** Only offers that were sent; those still prepared in the office stay hidden. */
    private function find(string $token): JobOffer
    {
        return JobOffer::with('application.vacancy', 'department', 'user')->where('token', $token)->whereNotNull('sent_at')->firstOrFail();
    }
}
