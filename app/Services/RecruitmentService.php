<?php

namespace App\Services;

use App\Http\Controllers\Office\AttachmentController;
use App\Mail\CandidateMail;
use App\Models\EmployeeFile;
use App\Models\EmployeeStep;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\PayProfile;
use App\Models\SalaryRevision;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\OfficeNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecruitmentService
{
    public function __construct(private MeetingService $meetings) {}

    /** Those who hear about a vacancy: the person responsible, or everybody who recruits. */
    public function team(Vacancy $vacancy): Collection
    {
        $owner = User::active()->permission('careers.manage')->whereKey($vacancy->owner_id ?? 0)->get();

        return $owner->isNotEmpty() ? $owner : User::active()->permission('careers.manage')->get();
    }

    /** Between the open stages, or back from a closed one. */
    public function move(JobApplication $application, string $status): void
    {
        DB::transaction(function () use ($application, $status) {
            $locked = JobApplication::lockForUpdate()->findOrFail($application->id);

            if ($locked->status === $status) {
                return;
            }

            if ($locked->status === 'hired') {
                $this->refuse('This candidate is already hired.');
            }

            $locked->update([
                'status' => $status, 'stage_at' => now(), 'closed_at' => null, 'closed_reason' => null, 'closed_note' => null,
                'reached' => max($locked->reached, (int) array_search($status, JobApplication::STAGES, true)),
            ]);
            $locked->record('moved the candidate to '.$status);
        });
    }

    /** Rejected by us, or withdrawn by the candidate. Interviews that were still to come are cancelled. */
    public function close(JobApplication $application, string $status, ?string $reason, ?string $note, User $by): void
    {
        DB::transaction(function () use ($application, $status, $reason, $note, $by) {
            $locked = JobApplication::with('interviews.meeting', 'interviews.scorecards')->lockForUpdate()->findOrFail($application->id);

            if (! $locked->isOpen()) {
                $this->refuse('This application is closed already.');
            }

            if ($locked->offers()->whereIn('status', ['pending', 'approved', 'sent', 'accepted'])->exists()) {
                $this->refuse('There is an open job offer. Withdraw the offer first.');
            }

            foreach ($locked->interviews->filter(fn ($i) => $i->meeting->starts_at->isFuture() && $i->scorecards->isEmpty()) as $interview) {
                $this->meetings->cancel($interview->meeting, $by, 'Interview cancelled');
            }

            $locked->offers()->whereIn('status', ['draft', 'rejected'])->update(['status' => 'withdrawn', 'decided_at' => now()]);
            $locked->update(['status' => $status, 'stage_at' => now(), 'closed_at' => now(), 'closed_reason' => $reason, 'closed_note' => $note]);
            $locked->record($status === 'rejected' ? 'rejected the candidate' : 'noted that the candidate withdrew');
        });
    }

    /** Ends the search when every place is filled. */
    public function hire(JobApplication $application): void
    {
        DB::transaction(function () use ($application) {
            $vacancy = Vacancy::lockForUpdate()->findOrFail($application->vacancy_id);
            $locked = JobApplication::lockForUpdate()->findOrFail($application->id);

            if (! $locked->isOpen()) {
                $this->refuse('This application is closed already.');
            }

            if ($locked->assessment()->value('result') !== 'passed') {
                $this->refuse('A department has to assess this candidate first, and the result must be a pass.');
            }

            if ($locked->offers()->live()->where('status', '!=', 'accepted')->exists()) {
                $this->refuse('The job offer is not accepted yet.');
            }

            if ($vacancy->applications()->where('status', 'hired')->count() >= $vacancy->openings) {
                $this->refuse('Every place of this vacancy is filled. Raise the number of places first.');
            }

            $locked->update(['status' => 'hired', 'stage_at' => now(), 'closed_at' => now(), 'reached' => count(JobApplication::STAGES)]);
            $locked->record('hired the candidate');

            if ($vacancy->applications()->where('status', 'hired')->count() >= $vacancy->openings) {
                $vacancy->update(['closed_at' => $vacancy->closed_at ?? now()]);
            }
        });
    }

    /** @param array<string, mixed> $data */
    public function answer(JobOffer $offer, bool $accept, array $data): void
    {
        DB::transaction(function () use ($offer, $accept, $data) {
            $locked = JobOffer::with('application')->lockForUpdate()->findOrFail($offer->id);

            // Staff may record a late yes. The candidate cannot give one online.
            if ($locked->status !== 'sent' || (! auth()->check() && $locked->displayStatus() === 'expired')) {
                throw ValidationException::withMessages(['decision' => 'This offer can no longer be answered.']);
            }

            $locked->update([...$data, 'status' => $accept ? 'accepted' : 'declined', 'decided_at' => now()]);
            $locked->application->record("{$locked->number} ".($accept ? 'accepted' : 'declined')." by {$data['decided_name']}");
        });

        $people = $this->team($offer->application->vacancy)->push($offer->user)->unique('id')->whereNull('deactivated_at')->where('id', '!=', auth()->id());
        Notification::send($people, new OfficeNotification($accept ? 'Job offer accepted' : 'Job offer declined', "{$data['decided_name']}, {$offer->job_title}", "/office/candidates/{$offer->job_application_id}", mail: true));
    }

    /**
     * The account is open: what was agreed goes into the employee file and the payroll.
     *
     * @param  array{type: string, ends_on: ?string, salary: ?int}|null  $contract  only without a signed offer
     */
    public function join(JobApplication $application, User $user, User $by, ?array $contract = null): void
    {
        $application->update(['user_id' => $user->id]);
        $application->record('created the employee');

        foreach (config('office.joining') as $title) {
            EmployeeStep::create(['user_id' => $user->id, 'kind' => 'joining', 'title' => $title]);
        }

        $offer = $application->offers()->where('status', 'accepted')->with('approvals')->latest('id')->first();

        if ($offer) {
            $user->update(['started_on' => $offer->starts_on]);
            PayProfile::create(['user_id' => $user->id, 'contract_type' => $offer->contract_type, 'contract_starts_on' => $offer->starts_on, 'contract_ends_on' => $offer->ends_on]);
            $approval = $offer->approvals->where('decision', 'approved')->last();
            SalaryRevision::create([
                'user_id' => $user->id, 'basic_salary' => $offer->salary, 'effective_on' => $offer->starts_on->copy()->startOfMonth(), 'reason' => "Job offer {$offer->number}",
                'status' => $approval ? 'approved' : 'pending', 'proposed_by' => $offer->user_id, 'decided_by' => $approval?->decided_by, 'decided_at' => $approval?->created_at,
            ]);
            $this->fileLetter($offer, $user);
        } elseif ($contract) {
            PayProfile::create(['user_id' => $user->id, 'contract_type' => $contract['type'], 'contract_starts_on' => $user->started_on, 'contract_ends_on' => $contract['ends_on']]);

            if ($contract['salary']) {
                SalaryRevision::create([
                    'user_id' => $user->id, 'basic_salary' => $contract['salary'], 'effective_on' => $user->started_on->copy()->startOfMonth(), 'reason' => 'New employee', 'status' => 'pending', 'proposed_by' => $by->id,
                ]);
                Notification::send(User::active()->permission('payroll.approve')->whereKeyNot($by->id)->get(),
                    new OfficeNotification('Salaries to approve', "{$user->name}, new employee", '/office/payroll/salaries', mail: true));
            }
        }

        Notification::send(User::active()->permission('people.manage')->whereKeyNot([$user->id, $by->id])->get(),
            new OfficeNotification('A new employee has joined', "{$user->name}. Complete the employee file and pay details.", "/office/people/{$user->id}", mail: true));
    }

    private function fileLetter(JobOffer $offer, User $user): void
    {
        $pdf = self::pdf($offer)->output();
        $path = 'attachments/'.now()->format('Y/m').'/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, $pdf);
        EmployeeFile::create(['user_id' => $user->id, 'added_by' => $offer->user_id, 'kind' => 'contract', 'name' => "Job offer {$offer->number}", 'visible' => true])
            ->attachments()->create(['user_id' => $offer->user_id, 'name' => "{$offer->number}.pdf", 'path' => $path, 'mime' => 'application/pdf', 'size' => strlen($pdf)]);
    }

    public static function pdf(JobOffer $offer): \Barryvdh\DomPDF\PDF
    {
        $offer->load('application', 'department', 'approvals.decider:id,name,job_title');

        return Pdf::loadView('pdf.offer', [
            'offer' => $offer, 'company' => Setting::company(), 'approver' => $offer->approvals->where('decision', 'approved')->last()?->decider,
            'client' => (object) ['name' => $offer->application->name, 'address' => $offer->application->phone, 'email' => $offer->application->email, 'tax_id' => null],
        ]);
    }

    /** The usual text for the candidate, with the names filled in. */
    public static function text(string $kind, JobApplication $application): array
    {
        return array_map(fn ($line) => strtr($line, [
            ':name' => $application->name, ':job' => $application->vacancy->title, ':company' => Setting::company()['name'],
        ]), config("office.recruitment.emails.{$kind}"));
    }

    /** Sent in the background; without mail settings nothing is sent. */
    public function email(JobApplication $application, string $kind, string $extra = ''): void
    {
        if (Setting::canSendMail()) {
            ['subject' => $subject, 'body' => $body] = self::text($kind, $application);
            Mail::to($application->email)->queue((new CandidateMail($subject, trim($body."\n\n".$extra)))->afterCommit());
        }
    }

    public function delete(JobApplication $application): void
    {
        if ($application->user_id || $application->offers()->where('status', 'accepted')->exists()) {
            $this->refuse('A candidate who accepted an offer stays in the records.');
        }

        DB::transaction(function () use ($application) {
            AttachmentController::purge($application);
            $application->assessment()->get()->each(AttachmentController::purge(...));
            $application->interviews()->with('meeting')->get()->each(fn ($i) => $i->meeting->delete());
            $application->offers()->get()->each(fn ($o) => $o->approvals()->delete());
            $application->activities()->delete();
            $application->delete();
        });
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
