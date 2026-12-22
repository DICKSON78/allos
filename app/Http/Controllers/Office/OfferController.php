<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Mail\CandidateMail;
use App\Models\Department;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\PayProfile;
use App\Models\Setting;
use App\Services\ApprovalService;
use App\Services\RecruitmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** One person prepares an offer, another one approves the pay, then the candidate signs it online. */
class OfferController extends Controller
{
    private const FILTERS = ['draft', 'pending', 'approved', 'rejected', 'sent', 'expired', 'accepted', 'declined', 'withdrawn'];

    public function __construct(private RecruitmentService $recruitment) {}

    public function index(Request $request): Response
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(self::FILTERS)]])['status'] ?? null;

        return Inertia::render('office/recruitment/offers', [
            'offers' => JobOffer::with('application.vacancy:id,title', 'user:id,name')
                ->when($status, fn ($q) => match ($status) {
                    'expired' => $q->where('status', 'sent')->whereDate('valid_until', '<', today()),
                    'sent' => $q->where('status', 'sent')->whereDate('valid_until', '>=', today()),
                    default => $q->where('status', $status),
                })->latest('id')->paginate(30)->withQueryString()
                ->through(fn ($o) => [...$o->only('id', 'number', 'job_title', 'salary', 'user'), 'candidate' => $o->application->name, 'vacancy' => $o->application->vacancy->title, 'starts_on' => $o->starts_on->toDateString(), 'valid_until' => $o->valid_until->toDateString(), 'display_status' => $o->displayStatus()]),
            'statuses' => self::FILTERS, 'status' => $status,
        ]);
    }

    public function show(Request $request, JobOffer $offer): Response
    {
        $offer->load('application.vacancy:id,title', 'department:id,name', 'user:id,name', 'approvals.decider:id,name');
        $manage = $request->user()->can('careers.manage');

        return Inertia::render('office/recruitment/offer', [
            'offer' => [
                ...$offer->makeHidden('application', 'approvals', 'strokes')->toArray(), 'display_status' => $offer->displayStatus(), 'approvals' => $offer->approvals,
                'candidate' => $offer->application->only('id', 'name', 'email', 'status'), 'vacancy' => $offer->application->vacancy->title,
                'link' => $manage && in_array($offer->status, ['sent', 'accepted', 'declined'], true) ? $offer->publicUrl() : null,
            ],
            'canMail' => Setting::canSendMail(), 'contracts' => PayProfile::CONTRACTS, 'departments' => Department::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** What the form starts with. */
    public static function start(JobApplication $candidate): array
    {
        $vacancy = $candidate->vacancy;
        $last = JobOffer::latest('id')->first(['benefits', 'terms', 'probation_months']);

        return [
            'job_title' => $vacancy->title, 'department_id' => Department::where('name', $vacancy->department)->value('id'), 'place' => $vacancy->location,
            'contract_type' => ['part_time' => 'part_time', 'contract' => 'fixed_term', 'internship' => 'internship'][$vacancy->type] ?? 'permanent',
            'valid_until' => today()->addDays(7)->toDateString(), 'probation_months' => $last->probation_months ?? 3, 'benefits' => $last?->benefits, 'terms' => $last?->terms,
        ];
    }

    public function store(Request $request, JobApplication $candidate): RedirectResponse
    {
        $data = $this->validated($request);
        $offer = DB::transaction(function () use ($candidate, $data, $request) {
            $locked = JobApplication::lockForUpdate()->findOrFail($candidate->id);

            if (! $locked->isOpen() || $locked->offers()->live()->exists()) {
                throw ValidationException::withMessages(['job_title' => 'This candidate is closed or has an offer already.']);
            }

            $offer = $locked->offers()->create([...$data, 'number' => JobOffer::nextNumber(), 'status' => 'draft', 'user_id' => $request->user()->id, 'token' => Str::random(48)]);
            $locked->record("prepared the offer {$offer->number}");

            return $offer;
        }, 3);

        return $this->done('Offer prepared. Check it, then ask for approval.', "/office/offers/{$offer->id}");
    }

    public function update(Request $request, JobOffer $offer): RedirectResponse
    {
        $data = $this->validated($request);
        $this->change($offer, ['draft', 'rejected'], fn ($o) => $o->update([...$data, 'status' => 'draft']));

        return $this->done('Offer updated.');
    }

    public function destroy(JobOffer $offer): RedirectResponse
    {
        $this->change($offer, ['draft', 'rejected'], function ($o) {
            $o->approvals()->delete();
            $o->application->record("deleted the offer {$o->number}");
            $o->delete();
        });

        return $this->done('Offer deleted.', "/office/candidates/{$offer->job_application_id}");
    }

    public function submit(Request $request, JobOffer $offer, ApprovalService $approvals): RedirectResponse
    {
        // Whoever asks is the one who may not approve it.
        $this->change($offer, ['draft'], fn ($o) => $o->update(['status' => 'pending', 'user_id' => $request->user()->id]));
        $approvals->submitted($offer->fresh('user'));

        return $this->done('Sent for approval.');
    }

    public function decide(Request $request, JobOffer $offer, ApprovalService $approvals): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $approvals->decide($offer, $request->user(), (bool) $data['approve'], $data['comment'] ?? null);
        $offer->application->record("{$offer->number} ".($data['approve'] ? 'approved' : 'not approved'));

        return $this->done($data['approve'] ? 'Offer approved.' : 'Offer rejected.');
    }

    /** For offers handed over in another way than the email of the office. */
    public function send(JobOffer $offer): RedirectResponse
    {
        $this->release($offer);

        return $this->done('Marked as sent. Copy the link for the candidate.');
    }

    public function email(Request $request, JobOffer $offer): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:5000']]);
        abort_unless(in_array($offer->status, ['approved', 'sent'], true), 422, 'This offer cannot be sent.');
        $this->stillValid($offer, 'message');

        if (! Setting::canSendMail()) {
            throw ValidationException::withMessages(['message' => 'Email is not set up yet. An administrator can do it under Settings.']);
        }

        if ($offer->status === 'approved') {
            $this->release($offer);
        }

        try {
            Mail::to($offer->application->email)->send(new CandidateMail("Job offer: {$offer->job_title}", $data['message'], 'Read and answer', $offer->publicUrl(), RecruitmentService::pdf($offer->fresh())->output(), "{$offer->number}.pdf"));
        } catch (TransportExceptionInterface $e) {
            report($e);

            throw ValidationException::withMessages(['message' => 'The email could not be sent. The offer is open now, so you can copy its link, or check the mail settings and try again.']);
        }

        $offer->application->record("emailed the offer {$offer->number}");

        return $this->done("Offer sent to {$offer->application->email}.");
    }

    /** What the candidate said by phone or on paper. */
    public function answer(Request $request, JobOffer $offer): RedirectResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->recruitment->answer($offer, (bool) $data['accept'], ['decided_name' => $offer->application->name, 'decision_note' => $data['note'] ?? null]);

        return $this->done('Answer saved.');
    }

    public function extend(Request $request, JobOffer $offer): RedirectResponse
    {
        $data = $request->validate(['valid_until' => ['required', 'date', 'after_or_equal:today']]);
        $this->change($offer, ['approved', 'sent'], fn ($o) => $o->update($data));
        $offer->application->record("gave more time for the offer {$offer->number}");

        return $this->done('Offer updated.');
    }

    public function withdraw(Request $request, JobOffer $offer): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->change($offer, ['pending', 'approved', 'sent', 'accepted'], function ($o) use ($data) {
            if ($o->application->status === 'hired') {
                throw ValidationException::withMessages(['note' => 'The candidate is already hired.']);
            }

            $o->update(['status' => 'withdrawn', 'decision_note' => $data['note'] ?? $o->decision_note]);
            $o->application->record("withdrew the offer {$o->number}");
        });

        return $this->done('Offer withdrawn.');
    }

    public function pdf(JobOffer $offer): \Illuminate\Http\Response
    {
        return RecruitmentService::pdf($offer)->download("{$offer->number}.pdf");
    }

    private function release(JobOffer $offer): void
    {
        $this->stillValid($offer, 'valid_until');
        $this->change($offer, ['approved'], function ($o) {
            $o->update(['status' => 'sent', 'sent_at' => now()]);
            $o->application->record("sent the offer {$o->number}");

            if ($o->application->isOpen()) {
                $this->recruitment->move($o->application, 'offer');
            }
        });
        $offer->refresh();
    }

    private function stillValid(JobOffer $offer, string $field): void
    {
        if ($offer->valid_until->endOfDay()->isPast()) {
            throw ValidationException::withMessages([$field => 'The last day to answer has passed. Give more time first.']);
        }
    }

    /** Runs the change only while the offer is still in one of these states. */
    private function change(JobOffer $offer, array $from, callable $change): void
    {
        DB::transaction(function () use ($offer, $from, $change) {
            $locked = JobOffer::with('application')->lockForUpdate()->findOrFail($offer->id);
            abort_unless(in_array($locked->status, $from, true), 422, 'This offer has changed in the meantime.');
            $change($locked);
        });
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'job_title' => ['required', 'string', 'max:255'], 'department_id' => ['nullable', 'exists:departments,id'], 'contract_type' => ['required', Rule::in(PayProfile::CONTRACTS)],
            'salary' => ['required'], 'starts_on' => ['required', 'date'], 'ends_on' => ['nullable', 'required_if:contract_type,fixed_term', 'date', 'after_or_equal:starts_on'],
            'probation_months' => ['nullable', 'integer', 'between:0,12'], 'place' => ['nullable', 'string', 'max:255'],
            'benefits' => ['nullable', 'string', 'max:5000'], 'terms' => ['nullable', 'string', 'max:10000'], 'valid_until' => ['required', 'date', 'after_or_equal:today'],
        ], ['ends_on.required_if' => 'A fixed-term contract needs a last day.']);

        return [...$data, 'salary' => $this->money($data['salary'], 'TZS', 'salary'), 'probation_months' => (int) ($data['probation_months'] ?? 0)];
    }
}
