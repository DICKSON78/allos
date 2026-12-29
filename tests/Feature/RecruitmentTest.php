<?php

namespace Tests\Feature;

use App\Mail\CandidateMail;
use App\Models\Assessment;
use App\Models\Department;
use App\Models\EmployeeFile;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Meeting;
use App\Models\PayProfile;
use App\Models\Room;
use App\Models\SalaryRevision;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\OfficeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private Vacancy $vacancy;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->hr = $this->person('HR');
        $this->vacancy = Vacancy::create(['title' => 'Developer', 'slug' => 'developer', 'location' => 'Dar es Salaam', 'type' => 'full_time', 'body' => 'Build', 'published_at' => now()->subHour(), 'criteria' => ['Skills', 'Teamwork']]);
        $this->actingAs($this->hr);
    }

    private function candidate(string $name = 'Asha Juma', array $data = []): JobApplication
    {
        return JobApplication::create(['vacancy_id' => $this->vacancy->id, 'name' => $name, 'email' => str_replace(' ', '.', strtolower($name)).'@example.com', 'phone' => '0700', 'status' => 'received', 'stage_at' => now(), ...$data]);
    }

    /** @param list<User> $people */
    private function interview(JobApplication $candidate, array $people, array $data = []): Interview
    {
        $this->post("/office/candidates/{$candidate->id}/interviews", [
            'kind' => 'in_person', 'starts_at' => now()->addDay()->setTime(10, 0)->toDateTimeString(), 'ends_at' => now()->addDay()->setTime(11, 0)->toDateTimeString(), 'attendee_ids' => array_map(fn ($p) => $p->id, $people), ...$data,
        ])->assertSessionHasNoErrors();

        return Interview::latest('id')->first();
    }

    private function offer(JobApplication $candidate, array $data = []): JobOffer
    {
        $this->post("/office/candidates/{$candidate->id}/offers", [
            'job_title' => 'Developer', 'contract_type' => 'permanent', 'salary' => '1,500,000', 'starts_on' => now()->addMonth()->startOfMonth()->addDays(4)->toDateString(), 'valid_until' => today()->addDays(7)->toDateString(), 'probation_months' => 3, ...$data,
        ])->assertSessionHasNoErrors();

        return JobOffer::latest('id')->first();
    }

    private function sentOffer(JobApplication $candidate): JobOffer
    {
        $offer = $this->offer($candidate);
        $this->post("/office/offers/{$offer->id}/submit")->assertSessionHasNoErrors();
        $this->actingAs($this->person('Director'))->post("/office/offers/{$offer->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post("/office/offers/{$offer->id}/send")->assertSessionHasNoErrors();

        return $offer->fresh();
    }

    /** The department gives its result, and HR carries on. */
    private function assessed(JobApplication $candidate, float $score = 80): Assessment
    {
        $lead = $this->person();
        $department = Department::firstOrCreate(['name' => 'Software'], ['lead_id' => $lead->id]);
        $this->post("/office/candidates/{$candidate->id}/assessment", ['department_id' => $department->id, 'pass_mark' => 50])->assertSessionHasNoErrors();
        $assessment = $candidate->assessment()->sole();
        $this->actingAs($department->lead)->post("/office/assessments/{$assessment->id}", ['score' => $score])->assertSessionHasNoErrors();
        $this->actingAs($this->hr);

        return $assessment->fresh();
    }

    private function asOutsider(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->flush();
    }

    public function test_an_application_from_the_website_reaches_the_person_responsible(): void
    {
        Notification::fake();
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $manager = $this->person('Manager');
        $this->put("/office/vacancies/{$this->vacancy->id}", ['title' => 'Developer', 'location' => 'Dar', 'type' => 'full_time', 'body' => 'x', 'published' => true, 'openings' => 2, 'owner_id' => $manager->id, 'criteria' => "Skills\n\n Teamwork \nSkills"])->assertSessionHasNoErrors();
        $this->assertSame(['Skills', 'Teamwork'], $this->vacancy->fresh()->criteria);
        $this->asOutsider();
        // Internal choices never reach the public page.
        $this->get('/careers/developer')->assertInertia(fn ($page) => $page->missing('vacancy.criteria')->missing('vacancy.owner_id')->missing('vacancy.openings'));
        $this->asApplicant($this->applicant(['name' => 'Asha', 'email' => 'asha@example.com']));
        $this->post('/careers/developer', ['source' => 'linkedin', 'cv' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $candidate = JobApplication::sole();
        $this->assertSame(['received', 'linkedin'], [$candidate->status, $candidate->source]);
        $this->assertSame('cv.pdf', $candidate->cv->name);
        Notification::assertSentTo($manager, OfficeNotification::class);
        Notification::assertNotSentTo($this->hr, OfficeNotification::class);
        Mail::assertQueued(CandidateMail::class, fn ($m) => $m->hasTo('asha@example.com') && str_contains($m->text, 'Dear Asha'));

        $this->actingAs($this->hr)->post("/office/vacancies/{$this->vacancy->id}/toggle");
        $this->get('/careers')->assertInertia(fn ($page) => $page->has('vacancies', 0));
        $this->asApplicant($this->applicant(['email' => 'b@example.com']))->post('/careers/developer', ['cv' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')])->assertSessionHasErrors('cv');
        $this->get("/office/vacancies/{$this->vacancy->id}/applications")->assertRedirect("/office/vacancies/{$this->vacancy->id}");
    }

    public function test_candidates_are_added_moved_noted_and_rejected(): void
    {
        $form = ['vacancy_id' => $this->vacancy->id, 'name' => 'Neema', 'email' => 'neema@example.com', 'phone' => '0711', 'source' => 'referral', 'referred_by' => 'Juma'];
        $this->post('/office/candidates', [...$form, 'cv' => UploadedFile::fake()->create('neema.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $this->post('/office/candidates', $form)->assertSessionHasErrors('email');
        $candidate = JobApplication::sole();
        $url = "/office/candidates/{$candidate->id}";
        $this->put($url, [...$form, 'phone' => '0722', 'cv' => UploadedFile::fake()->create('new.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame(['0722', 'new.pdf'], [$candidate->fresh()->phone, $candidate->fresh()->cv->name]);

        $this->post("{$url}/move", ['status' => 'shortlisted'])->assertSessionHasNoErrors();
        $this->post("{$url}/move", ['status' => 'hired'])->assertSessionHasErrors('status');
        $this->post("{$url}/notes", ['body' => 'Good portfolio'])->assertSessionHasNoErrors();
        $note = $candidate->notes()->sole();
        $this->actingAs($this->person('Manager'))->put("/office/candidates/notes/{$note->id}", ['body' => 'x'])->assertForbidden();
        $this->delete("/office/candidates/notes/{$note->id}")->assertForbidden();
        $this->actingAs($this->hr);

        $this->post("{$url}/reject", ['note' => 'x'])->assertSessionHasErrors('reason');
        $this->post("{$url}/reject", ['reason' => 'experience'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'experience', 1], [$candidate->refresh()->status, $candidate->closed_reason, $candidate->reached]);
        $this->post("{$url}/reject", ['reason' => 'skills'])->assertSessionHasErrors('status');
        $this->post("{$url}/move", ['status' => 'received'])->assertSessionHasNoErrors();
        $this->assertNull($candidate->refresh()->closed_at);
        $this->get('/office/candidates?search=neema&status=received')->assertInertia(fn ($page) => $page->has('candidates.data', 1));
        $this->get('/office/candidates?status=rejected')->assertInertia(fn ($page) => $page->has('candidates.data', 0));
        $this->assertStringContainsString('neema@example.com', $this->get('/office/candidates/export')->streamedContent());
        $this->get($url)->assertOk();

        $this->delete($url)->assertRedirect("/office/vacancies/{$this->vacancy->id}");
        $this->assertDatabaseCount('job_applications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_interviews_use_rooms_and_calendars_and_keep_points_apart(): void
    {
        [$one, $two, $other] = [$this->person(), $this->person(), $this->person()];
        $room = Room::create(['name' => 'Board room']);
        $candidate = $this->candidate();
        $candidate->update(['cv_id' => $candidate->attach(UploadedFile::fake()->create('cv.pdf', 5, 'application/pdf'), null)->id]);
        $secret = $candidate->attach(UploadedFile::fake()->create('id-card.pdf', 5, 'application/pdf'), $this->hr->id);
        $interview = $this->interview($candidate, [$one, $two], ['room_id' => $room->id]);
        $this->assertSame('interview', $candidate->fresh()->status);
        $this->assertEqualsCanonicalizing([$one->id, $two->id], $interview->meeting->attendees->pluck('id')->all());
        $this->assertSame("/office/interviews/{$interview->id}", $one->notifications()->sole()->data['url']);

        // The same room at the same time is refused, and nothing is left behind.
        $this->post("/office/candidates/{$candidate->id}/interviews", ['kind' => 'video', 'room_id' => $room->id, 'starts_at' => $interview->meeting->starts_at->addMinutes(30)->toDateTimeString(), 'ends_at' => $interview->meeting->ends_at->addHour()->toDateTimeString(), 'attendee_ids' => [$one->id]])->assertSessionHasErrors('room_id');
        $this->assertDatabaseCount('meetings', 1);

        // Interviews are changed on their own page only.
        $this->delete("/office/meetings/{$interview->meeting_id}")->assertForbidden();
        $score = ['scores' => [4, 5], 'recommendation' => 'yes', 'comment' => 'Calm and clear'];
        $this->actingAs($one)->post("/office/interviews/{$interview->id}/score", $score)->assertSessionHasErrors('scores');
        $this->travelTo($interview->meeting->starts_at->addMinutes(5));

        $this->get('/office')->assertInertia(fn ($page) => $page->where('stats.Scorecards to fill in', 1));
        $this->get("/office/meetings/{$interview->meeting_id}")->assertOk();
        $this->get("/office/attachments/{$candidate->cv_id}")->assertOk();
        $this->get("/office/attachments/{$secret->id}")->assertForbidden();
        $this->get("/office/candidates/{$candidate->id}")->assertForbidden();
        $this->post("/office/interviews/{$interview->id}/score", [...$score, 'scores' => [4]])->assertSessionHasErrors('scores');
        $this->post("/office/interviews/{$interview->id}/score", [...$score, 'scores' => [4, 6]])->assertSessionHasErrors('scores.1');
        $this->post("/office/interviews/{$interview->id}/score", $score)->assertSessionHasNoErrors();
        $this->assertSame(['Skills' => 4, 'Teamwork' => 5], $interview->scorecards()->sole()->scores);
        $this->assertSame('held', $interview->fresh()->status);

        // The second interviewer sees the first points only after giving their own.
        $this->actingAs($two)->get("/office/interviews/{$interview->id}")->assertInertia(fn ($page) => $page->has('interview.scorecards', 0)->where('interview.hidden', 1));
        $this->post("/office/interviews/{$interview->id}/score", [...$score, 'scores' => [2, 3], 'recommendation' => 'no'])->assertSessionHasNoErrors();
        $this->get("/office/interviews/{$interview->id}")->assertInertia(fn ($page) => $page->has('interview.scorecards', 2)->where('interview.hidden', 0));

        $this->actingAs($other)->get("/office/interviews/{$interview->id}")->assertNotFound();
        $this->post("/office/interviews/{$interview->id}/score", $score)->assertForbidden();
        $this->get("/office/attachments/{$candidate->cv_id}")->assertForbidden();
        $this->get('/office/interviews')->assertInertia(fn ($page) => $page->has('coming', 0));

        $this->actingAs($this->hr)->get("/office/candidates/{$candidate->id}")->assertInertia(fn ($page) => $page->where('candidate.rating', 3.5));
        $this->delete("/office/interviews/{$interview->id}")->assertSessionHasErrors('interview');
        $this->post("/office/interviews/{$interview->id}/mark", ['status' => 'no_show'])->assertSessionHasErrors('status');
        $this->put("/office/interviews/{$interview->id}", ['kind' => 'phone', 'starts_at' => now()->toDateTimeString(), 'ends_at' => now()->addHour()->toDateTimeString(), 'attendee_ids' => [$one->id]])->assertSessionHasErrors('attendee_ids');
    }

    public function test_rejecting_cancels_interviews_that_are_still_to_come(): void
    {
        $staff = $this->person();
        $candidate = $this->candidate();
        $this->interview($candidate, [$staff]);
        $this->candidate('Second One', ['status' => 'shortlisted']);
        $this->candidate('Third One', ['status' => 'hired']);
        $this->post("/office/vacancies/{$this->vacancy->id}/reject-rest", ['reason' => 'position_filled'])->assertSessionHasNoErrors();
        $this->assertSame(2, JobApplication::where('status', 'rejected')->count());
        $this->assertSame(1, JobApplication::where('status', 'hired')->count());
        $this->assertDatabaseCount('interviews', 0);
        $this->assertSame(0, Meeting::count());
        $this->assertSame('Interview cancelled', $staff->notifications()->latest('id')->get()->pluck('data.title')->first(fn ($t) => $t === 'Interview cancelled'));
    }

    public function test_a_vacancy_is_deleted_with_all_its_candidates(): void
    {
        [$one, $two] = [$this->candidate(), $this->candidate('Second One')];
        $this->interview($one, [$this->person()]);
        $this->offer($two);
        $one->attach(UploadedFile::fake()->create('cv.pdf', 5, 'application/pdf'), null);
        $this->delete("/office/vacancies/{$this->vacancy->id}")->assertRedirect('/office/vacancies');

        foreach (['vacancies', 'job_applications', 'interviews', 'meetings', 'job_offers', 'attachments', 'activities'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_offer_is_approved_by_somebody_else_and_signed_by_the_candidate(): void
    {
        $candidate = $this->candidate();
        $url = "/office/candidates/{$candidate->id}";
        $this->post("{$url}/offers", ['job_title' => 'Developer', 'contract_type' => 'fixed_term', 'salary' => '0', 'starts_on' => today()->toDateString(), 'valid_until' => today()->toDateString()])->assertSessionHasErrors('ends_on');
        $offer = $this->offer($candidate);
        $this->assertSame([1500000, 'draft'], [$offer->salary, $offer->status]);
        $this->post("{$url}/offers", ['job_title' => 'Again', 'contract_type' => 'permanent', 'salary' => '5', 'starts_on' => today()->toDateString(), 'valid_until' => today()->toDateString()])->assertSessionHasErrors('job_title');
        $this->get("/offer/{$offer->token}")->assertNotFound();
        $this->post("/office/offers/{$offer->id}/send")->assertStatus(422);
        $this->post("/office/offers/{$offer->id}/submit")->assertSessionHasNoErrors();
        $this->put("/office/offers/{$offer->id}", ['job_title' => 'x', 'contract_type' => 'permanent', 'salary' => '9', 'starts_on' => today()->toDateString(), 'valid_until' => today()->toDateString()])->assertStatus(422);
        $this->post("/office/offers/{$offer->id}/decide", ['approve' => true])->assertForbidden();

        // Managers recruit but do not see pay.
        $this->actingAs($this->person('Manager'))->get("/office/offers/{$offer->id}")->assertForbidden();
        $this->get($url)->assertInertia(fn ($page) => $page->has('offers', 1)->missing('offers.0.salary')->where('offerStart', null)->where('canOffer', false));

        $director = $this->person('Director');
        $this->actingAs($director)->get('/office')->assertInertia(fn ($page) => $page->where('stats.Waiting for my approval', 1));
        $this->get("/office/offers/{$offer->id}")->assertInertia(fn ($page) => $page->where('offer.link', null)->missing('offer.token'));
        $this->post("/office/offers/{$offer->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->post("/office/offers/{$offer->id}/send")->assertForbidden();
        $this->actingAs($this->hr)->post("/office/offers/{$offer->id}/send")->assertSessionHasNoErrors();
        $this->assertSame('offer', $candidate->fresh()->status);
        $this->post("{$url}/reject", ['reason' => 'salary'])->assertSessionHasErrors('status');
        $this->assessed($candidate);
        $this->post("{$url}/employee", ['name' => 'Asha', 'email' => 'asha@allos.example', 'job_title' => 'Developer', 'started_on' => today()->toDateString(), 'contract_type' => 'permanent'])->assertSessionHasErrors('status');
        $this->assertStringStartsWith('%PDF', $this->get("/office/offers/{$offer->id}/pdf")->getContent());

        $this->asOutsider();
        $public = "/offer/{$offer->token}";
        $this->get($public)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn ($page) => $page->where('offer.salary', 1500000)->missing('offer.decided_ip'));
        $this->assertNotNull($offer->fresh()->viewed_at);
        $this->post("{$public}/accept", ['name' => 'Asha Juma', 'signature' => json_encode(['typed' => 'Somebody Else'])])->assertSessionHasErrors('signature');
        $this->post("{$public}/accept", ['name' => 'Asha Juma', 'signature' => json_encode(['typed' => 'Asha Juma'])])->assertSessionHasNoErrors();
        $this->post("{$public}/decline", ['name' => 'Asha Juma'])->assertSessionHasErrors('decision');
        $this->assertSame('accepted', $offer->fresh()->status);
        $this->assertStringStartsWith('%PDF', $this->get("{$public}/pdf")->getContent());
    }

    public function test_offers_expire_and_can_be_withdrawn(): void
    {
        $candidate = $this->candidate();
        $offer = $this->sentOffer($candidate);
        $this->travel(9)->days();
        $this->asOutsider();
        $answer = ['name' => 'Asha Juma', 'signature' => json_encode(['typed' => 'Asha Juma'])];
        $this->get("/offer/{$offer->token}")->assertInertia(fn ($page) => $page->where('offer.status', 'expired'));
        $this->post("/offer/{$offer->token}/accept", $answer)->assertSessionHasErrors('decision');
        $this->actingAs($this->hr)->get('/office/offers?status=expired')->assertInertia(fn ($page) => $page->has('offers.data', 1));
        $this->post("/office/offers/{$offer->id}/extend", ['valid_until' => today()->addDays(3)->toDateString()])->assertSessionHasNoErrors();
        $this->post("/office/offers/{$offer->id}/withdraw", ['note' => 'Budget'])->assertSessionHasNoErrors();
        $this->asOutsider();
        $this->get("/offer/{$offer->token}")->assertInertia(fn ($page) => $page->where('offer.status', 'withdrawn')->missing('offer.salary'));
        $this->get("/offer/{$offer->token}/pdf")->assertNotFound();
        $this->post("/offer/{$offer->token}/accept", $answer)->assertSessionHasErrors('decision');
        $this->actingAs($this->hr);
        $this->offer($candidate);
        $this->assertSame(['withdrawn', 'draft'], $candidate->offers()->orderBy('id')->pluck('status')->all());
    }

    public function test_a_hired_candidate_becomes_an_employee_with_the_agreed_pay(): void
    {
        $candidate = $this->candidate();
        $offer = $this->sentOffer($candidate);
        $this->asOutsider();
        $this->post("/offer/{$offer->token}/accept", ['name' => 'Asha Juma', 'signature' => json_encode([[10, 10, 20, 20, 30, 30, 40, 40, 50, 50, 60, 60, 70, 70, 80, 80]])])->assertSessionHasNoErrors();
        $url = "/office/candidates/{$candidate->id}";
        $second = $this->candidate('Late Person');
        $department = Department::create(['name' => 'Software', 'lead_id' => $this->person()->id]);
        $employee = ['name' => 'Asha Juma', 'email' => 'asha@allos.example', 'department_id' => $department->id, 'job_title' => 'Developer'];
        $this->actingAs($this->person('Manager'))->post("{$url}/employee", $employee)->assertForbidden();
        // The department speaks first.
        $this->actingAs($this->hr)->post("{$url}/employee", $employee)->assertSessionHasErrors('status');
        $this->assessed($candidate, 40);
        $this->post("{$url}/employee", $employee)->assertSessionHasErrors('status');
        $this->assertFalse(User::where('email', 'asha@allos.example')->exists());
        $this->actingAs($department->lead)->post("/office/assessments/{$candidate->assessment->id}", ['score' => 75])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post("{$url}/employee", $employee)->assertSessionHasNoErrors();
        $this->assertSame('hired', $candidate->fresh()->status);
        $this->assertNotNull($this->vacancy->fresh()->closed_at);
        $this->post("{$url}/employee", [...$employee, 'email' => 'again@allos.example'])->assertSessionHasErrors('status');
        $this->assessed($second);
        $this->post("/office/candidates/{$second->id}/employee", [...$employee, 'email' => 'late@allos.example', 'started_on' => today()->toDateString(), 'contract_type' => 'permanent'])->assertSessionHasErrors('status');
        $this->assertFalse(User::where('email', 'late@allos.example')->exists());
        $this->delete($url)->assertSessionHasErrors('status');
        $this->delete("/office/vacancies/{$this->vacancy->id}")->assertSessionHasErrors('status');
        $this->assertDatabaseCount('job_applications', 2);

        $user = User::where('email', 'asha@allos.example')->sole();
        $this->assertSame($user->id, $candidate->fresh()->user_id);
        $this->assertSame($offer->starts_on->toDateString(), $user->started_on->toDateString());
        $this->assertSame('permanent', PayProfile::where('user_id', $user->id)->sole()->contract_type);
        $salary = SalaryRevision::where('user_id', $user->id)->sole();
        $this->assertSame([1500000, 'approved', '01'], [$salary->basic_salary, $salary->status, $salary->effective_on->format('d')]);
        $this->assertNotSame($salary->proposed_by, $salary->decided_by);
        $this->assertDatabaseCount('employee_steps', count(config('office.joining')));
        $file = EmployeeFile::where('user_id', $user->id)->sole()->attachments()->sole();
        Storage::disk('local')->assertExists($file->path);
        $this->actingAs(tap($user)->update(['must_change_password' => false]))->get("/office/attachments/{$file->id}")->assertOk();
    }

    public function test_a_department_uploads_its_results_and_hr_creates_the_employee(): void
    {
        [$lead, $other] = [$this->person(), $this->person()];
        $department = Department::create(['name' => 'Software']);
        [$asha, $juma, $late] = [$this->candidate('Asha Juma', ['status' => 'interview']), $this->candidate('Juma Ali', ['status' => 'interview']), $this->candidate('Late One')];
        $asha->update(['cv_id' => $asha->attach(UploadedFile::fake()->create('cv.pdf', 5, 'application/pdf'), null)->id]);
        $ask = "/office/vacancies/{$this->vacancy->id}/assessments";
        $form = ['department_id' => $department->id, 'pass_mark' => 60, 'due_on' => today()->addDay()->toDateString(), 'instructions' => 'Write a small program'];
        $this->post($ask, $form)->assertSessionHasErrors('assessor_id'); // nobody leads this department yet
        $department->update(['lead_id' => $lead->id]);
        $this->post($ask, $form)->assertSessionHasNoErrors();
        $this->post($ask, $form)->assertSessionHasErrors('department_id');
        $this->assertSame(2, Assessment::count());
        $this->assertSame('/office/assessments', $lead->notifications()->sole()->data['url']);
        $one = $asha->assessment;

        // Only the department answers, not HR and not a colleague.
        $this->post("/office/assessments/{$one->id}", ['score' => 90])->assertNotFound();
        $this->actingAs($other)->get("/office/assessments/{$one->id}")->assertNotFound();
        $this->get("/office/attachments/{$asha->cv_id}")->assertForbidden();
        $this->actingAs($lead)->get('/office')->assertInertia(fn ($page) => $page->where('stats.Candidates to assess', 2)->where('auth.assesses', true));
        $this->get('/office/assessments')->assertInertia(fn ($page) => $page->has('waiting', 2)->where('waiting.0.mine', true));
        $this->get("/office/assessments/{$one->id}")->assertOk();
        $this->get("/office/attachments/{$asha->cv_id}")->assertOk();
        $this->get("/office/candidates/{$asha->id}")->assertForbidden();
        $this->post("/office/assessments/{$one->id}", ['score' => 101])->assertSessionHasErrors('score');

        $table = $this->get("/office/assessments/template/{$this->vacancy->id}")->streamedContent();
        $this->assertStringContainsString($asha->email, $table);
        $this->assertStringNotContainsString($late->email, $table);
        $url = "/office/assessments/import/{$this->vacancy->id}";
        $csv = fn (string $text) => ['file' => UploadedFile::fake()->createWithContent('results.csv', $text)];
        $this->post($url, $csv("email,score\n{$asha->email},80\n{$late->email},70"))->assertSessionHasErrors('file');
        $this->post($url, $csv("email,score\n{$asha->email},eighty"))->assertSessionHasErrors('file');
        $this->assertSame(0, Assessment::whereNotNull('submitted_at')->count());
        $this->post($url, $csv("candidate;email;score;comment\nAsha;{$asha->email};72,5;Clean code\nJuma;{$juma->email};;"))->assertSessionHasNoErrors();
        $this->assertSame([72.5, 'passed', 'Clean code'], array_values($one->refresh()->only('score', 'result', 'comment')));
        $this->post("/office/assessments/{$juma->assessment->id}", ['score' => 59.5, 'file' => UploadedFile::fake()->create('answers.pdf', 5, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame('failed', $juma->assessment->fresh()->result);
        $answers = $juma->assessment->attachments()->sole();
        $this->get("/office/attachments/{$answers->id}")->assertOk();
        $this->actingAs($other)->get("/office/attachments/{$answers->id}")->assertForbidden();
        $this->actingAs($this->hr);
        $this->assertSame(2, $this->hr->notifications()->where('data', 'like', '%Assessment results%')->count());
        $this->delete("/office/candidates/{$asha->id}/assessment")->assertStatus(422);
        $this->post("/office/candidates/{$asha->id}/assessment", $form)->assertSessionHasErrors('department_id');
        $this->get("/office/vacancies/{$this->vacancy->id}")->assertInertia(fn ($page) => $page->has('candidates', 3));

        // Without a signed offer HR enters the contract, and the salary waits for somebody else.
        $director = $this->person('Director');
        $employee = ['name' => 'Asha Juma', 'email' => 'asha@allos.example', 'department_id' => $department->id, 'job_title' => 'Developer', 'started_on' => today()->toDateString(), 'contract_type' => 'fixed_term', 'salary' => '900,000'];
        $this->post("/office/candidates/{$asha->id}/employee", $employee)->assertSessionHasErrors('contract_ends_on');
        $this->post("/office/candidates/{$asha->id}/employee", [...$employee, 'contract_ends_on' => today()->addYear()->toDateString()])->assertSessionHasNoErrors();
        $user = User::where('email', 'asha@allos.example')->sole();
        $this->assertSame([true, 'Staff', $department->id], [$user->must_change_password, $user->roleName(), $user->department_id]);
        $salary = SalaryRevision::where('user_id', $user->id)->sole();
        $this->assertSame([900000, 'pending'], [$salary->basic_salary, $salary->status]);
        $this->assertSame('/office/payroll/salaries', $director->notifications()->sole()->data['url']);
        $this->get("/office/candidates/{$asha->id}")->assertInertia(fn ($page) => $page->where('candidate.user.id', $user->id)->where('assessment.result', 'passed'));
        // The result is part of the record now.
        $this->actingAs($lead)->post("/office/assessments/{$one->id}", ['score' => 10])->assertStatus(422);
        $this->actingAs($this->hr)->delete("/office/candidates/{$juma->id}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($answers->path);
    }

    public function test_reminders_and_report(): void
    {
        $staff = $this->person();
        $candidate = $this->candidate('Asha Juma', ['source' => 'referral']);
        $interview = $this->interview($candidate, [$staff]);
        $this->travelTo($interview->meeting->starts_at->addHours(3));
        $staff->notifications()->delete();
        $this->artisan('office:remind daily');
        $this->assertSame('Interview scorecards to fill in', $staff->notifications()->sole()->data['title']);
        $this->post("/office/interviews/{$interview->id}/mark", ['status' => 'no_show'])->assertSessionHasNoErrors();
        $staff->notifications()->delete();
        $this->artisan('office:remind daily');
        $this->assertSame(0, $staff->notifications()->count());
        $this->post("/office/candidates/{$candidate->id}/reject", ['reason' => 'no_show'])->assertSessionHasNoErrors();
        $this->get('/office/recruitment-report')->assertInertia(fn ($page) => $page->where('funnel.2.count', 1)->where('funnel.3.count', 0)->where('interviews.no_show', 1)->where('sources.0.id', 'referral')->where('reasons.0.id', 'no_show'));
        $this->get('/office/recruitment-report?year=2021')->assertInertia(fn ($page) => $page->where('funnel.0.count', 0));
    }
}
