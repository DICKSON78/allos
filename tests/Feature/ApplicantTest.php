<?php

namespace Tests\Feature;

use App\Mail\CandidateMail;
use App\Models\Applicant;
use App\Models\Audit;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\OfficeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ApplicantTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    private Vacancy $vacancy;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        config(['mail.default' => 'log']); // as before somebody sets up email
        $this->hr = $this->person('HR');
        $this->vacancy = Vacancy::create(['title' => 'Developer', 'slug' => 'developer', 'location' => 'Dar', 'type' => 'full_time', 'body' => 'Build', 'published_at' => now()->subHour()]);
    }

    private function cv(string $name = 'cv.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 20, 'application/pdf');
    }

    private function withMail(): void
    {
        config(['mail.default' => 'smtp']);
    }

    private function apply(Applicant $applicant): JobApplication
    {
        $this->asApplicant($applicant)->post('/careers/developer', ['cv' => $this->cv()])->assertSessionHasNoErrors();

        return $applicant->applications()->latest('id')->first();
    }

    private function interview(JobApplication $a): Interview
    {
        $this->actingAs($this->hr)->post("/office/candidates/{$a->id}/interviews", [
            'kind' => 'in_person', 'starts_at' => now()->addDay()->setTime(10, 0)->toDateTimeString(), 'ends_at' => now()->addDay()->setTime(11, 0)->toDateTimeString(), 'attendee_ids' => [$this->hr->id], 'agenda' => 'Ask about the gap',
        ])->assertSessionHasNoErrors();
        auth('web')->forgetUser();

        return $a->interviews()->latest('id')->first();
    }

    private function offer(JobApplication $a, string $status): JobOffer
    {
        return $a->offers()->create([
            'user_id' => $this->hr->id, 'number' => 'OFF-'.uniqid(), 'status' => $status, 'job_title' => 'Developer', 'contract_type' => 'permanent', 'salary' => 1500000, 'starts_on' => now()->addMonth(), 'valid_until' => now()->addWeek(),
            'token' => bin2hex(random_bytes(20)), 'sent_at' => in_array($status, ['sent', 'accepted'], true) ? now() : null,
        ]);
    }

    public function test_somebody_registers_from_an_advert_and_comes_back_to_it(): void
    {
        $this->get('/careers/developer')->assertInertia(fn ($p) => $p->where('me', null));
        $this->post('/careers/developer', ['cv' => $this->cv()])->assertRedirect('/applicant/login');
        $this->assertDatabaseCount('job_applications', 0);
        $this->get('/applicant/register?job=developer')->assertInertia(fn ($p) => $p->component('applicant/register')->where('job.title', 'Developer'));
        $form = ['name' => 'Asha', 'email' => ' Asha@Example.com ', 'phone' => '0700', 'password' => 'a-Good-pass-1', 'password_confirmation' => 'a-Good-pass-1'];
        $this->post('/applicant/register', $form)->assertSessionHasErrors('consent');
        $this->post('/applicant/register', [...$form, 'consent' => true, 'website' => 'spam'])->assertRedirect('/careers');
        $this->assertDatabaseCount('applicants', 0);
        $this->post('/applicant/register', [...$form, 'consent' => true, 'email_verified_at' => now()->toDateTimeString()])->assertRedirect('/careers/developer#apply');
        $me = Applicant::sole();
        $this->assertSame(['asha@example.com', null], [$me->email, $me->email_verified_at]);
        $this->assertTrue(Hash::check('a-Good-pass-1', $me->password));
        $this->get('/careers/developer')->assertInertia(fn ($p) => $p->where('me.email', 'asha@example.com')->where('me.verify', false)->where('applicant.name', 'Asha')->where('auth.user', null));
        $this->post('/applicant/logout')->assertRedirect('/careers');
        $this->post('/applicant/register', [...$form, 'consent' => true])->assertSessionHasErrors('email');
    }

    public function test_sign_in_is_limited_and_blocked_accounts_stay_out(): void
    {
        $me = $this->applicant();
        $try = fn (string $password) => $this->post('/applicant/login', ['email' => 'asha@example.com', 'password' => $password]);
        $try('wrong')->assertSessionHasErrors('email');
        $this->assertDatabaseHas('sign_ins', ['guard' => 'applicant', 'result' => 'wrong_password', 'email' => 'asha@example.com']);
        $this->assertDatabaseCount('login_blocks', 0);
        $try('password')->assertRedirect('/applicant');
        $this->get('/applicant')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // The office ends the session at once.
        $this->actingAs($this->hr)->post("/office/applicants/{$me->id}/block")->assertSessionHasNoErrors();
        auth('applicant')->forgetUser();
        $this->get('/applicant')->assertRedirect('/applicant/login');
        $try('password')->assertSessionHasErrors('email');
        $try('wrong');
        $try('wrong');
        $try('wrong')->assertStatus(429);
    }

    public function test_applicants_and_staff_do_not_open_the_pages_of_each_other(): void
    {
        $this->asApplicant($this->applicant());
        foreach (['/office', '/office/candidates', '/office/applicants', '/settings/profile'] as $page) {
            $this->get($page)->assertNotFound();
        }
        $this->assertGuest('web');
        auth('applicant')->forgetUser();
        $this->actingAs($this->hr)->get('/applicant')->assertRedirect('/applicant/login');
        $this->post('/applicant/login', ['email' => $this->hr->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($this->person())->get('/office/applicants')->assertForbidden();
    }

    public function test_a_new_password_ends_the_other_sessions(): void
    {
        $this->withMail();
        $me = $this->applicant();
        $this->post('/applicant/login', ['email' => $me->email, 'password' => 'password'])->assertRedirect('/applicant');
        $same = 'If this address has an account, a link is on its way to it.';
        $this->post('/applicant/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('status', $same);
        Mail::assertNothingQueued();
        $this->post('/applicant/forgot-password', ['email' => $me->email])->assertSessionHas('status', $same);
        $link = null;
        Mail::assertQueued(CandidateMail::class, function ($m) use (&$link) {
            $link = $m->link;

            return $m->hasTo('asha@example.com');
        });
        $token = basename((string) parse_url($link, PHP_URL_PATH));
        $form = ['token' => $token, 'email' => $me->email, 'password' => 'another-Pass-22', 'password_confirmation' => 'another-Pass-22'];
        $this->post('/applicant/reset-password', [...$form, 'token' => 'x'])->assertSessionHasErrors('email');
        $this->post('/applicant/reset-password', $form)->assertRedirect('/applicant/login');
        $this->post('/applicant/reset-password', $form)->assertSessionHasErrors('email');
        auth('applicant')->forgetUser();
        $this->get('/applicant')->assertRedirect('/applicant/login');
        $this->post('/applicant/login', ['email' => $me->email, 'password' => 'another-Pass-22'])->assertRedirect('/applicant');
    }

    public function test_the_office_hands_over_a_link_for_a_new_password(): void
    {
        $me = $this->applicant();
        $response = $this->actingAs($this->hr)->from("/office/applicants/{$me->id}")->post("/office/applicants/{$me->id}/link")->assertRedirect();
        $this->assertDatabaseHas('audits', ['event' => 'password_link', 'subject_type' => 'Applicant', 'user_id' => $this->hr->id]);
        $link = $response->getSession()->get('inertia.flash_data')['link'];
        $this->post('/applicant/reset-password', ['token' => basename((string) parse_url($link, PHP_URL_PATH)), 'email' => $me->email, 'password' => 'another-Pass-22', 'password_confirmation' => 'another-Pass-22'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('another-Pass-22', $me->fresh()->password));
    }

    public function test_older_applications_belong_to_whoever_proves_the_address(): void
    {
        $this->withMail();
        $old = JobApplication::create(['vacancy_id' => Vacancy::create(['title' => 'Old', 'slug' => 'old', 'location' => 'Dar', 'type' => 'contract', 'body' => 'x'])->id, 'name' => 'Asha', 'email' => 'asha@example.com', 'phone' => '1', 'status' => 'received']);
        $me = $this->applicant(['email_verified_at' => null]);
        $this->asApplicant($me)->get('/applicant')->assertInertia(fn ($p) => $p->has('applications', 0)->where('applicant.verify', true));
        $this->get("/applicant/applications/{$old->id}")->assertNotFound();
        $this->post('/careers/developer', ['cv' => $this->cv()])->assertSessionHasErrors('cv');

        $url = $me->verificationUrl();
        $this->get($url.'x')->assertForbidden();
        // The owner of the address opens the link of a stranger who used it: nothing happens.
        $this->asApplicant($this->applicant(['email' => 'other@example.com']))->get($url)->assertForbidden();
        auth('applicant')->forgetUser();
        $this->get($url)->assertRedirect('/applicant/login');
        $this->assertNull($me->fresh()->email_verified_at);

        $this->asApplicant($me)->get($url)->assertRedirect('/applicant');
        $this->assertNotNull($me->fresh()->email_verified_at);
        $this->assertSame($me->id, $old->fresh()->applicant_id);
        $this->post('/careers/developer', ['cv' => $this->cv()])->assertSessionHasNoErrors();
    }

    public function test_the_profile_goes_with_the_application_and_later_changes_do_not(): void
    {
        $me = $this->asApplicant($this->applicant())->app['auth']->guard('applicant')->user();
        $profile = [
            'name' => 'Asha J', 'phone' => '0755', 'city' => 'Arusha', 'headline' => 'Laravel developer', 'skills' => ['Laravel', 'React'], 'links' => ['https://example.com'],
            'languages' => [['name' => 'Swahili', 'level' => 'native']], 'education' => [['school' => 'UDSM', 'degree' => 'BSc', 'from' => 2015, 'to' => 2018]],
            'experience' => [['company' => 'X', 'title' => 'Developer', 'from' => '2019-02', 'to' => null, 'text' => 'Built things']],
        ];
        $this->put('/applicant/profile', [...$profile, 'links' => ['javascript:alert(1)']])->assertSessionHasErrors('links.0');
        $this->put('/applicant/profile', [...$profile, 'education' => [['school' => 'A', 'from' => 2018, 'to' => 2015]]])->assertSessionHasErrors('education.0.to');
        $this->put('/applicant/profile', [...$profile, 'blocked_at' => null, 'email' => 'x@example.com'])->assertSessionHasNoErrors();
        $this->assertSame('asha@example.com', $me->fresh()->email);
        $this->post('/applicant/cv', ['cv' => UploadedFile::fake()->create('cv.exe', 5)])->assertSessionHasErrors('cv');
        $this->post('/applicant/cv', ['cv' => $this->cv('mine.pdf')])->assertSessionHasNoErrors();

        $this->vacancy->update(['questions' => [
            ['text' => 'Do you drive?', 'kind' => 'yes_no', 'required' => true, 'options' => []], ['text' => 'Which city?', 'kind' => 'choice', 'required' => false, 'options' => ['Dar', 'Dodoma']],
        ]]);
        $this->asApplicant($me->fresh());
        $this->post('/careers/developer')->assertSessionHasErrors('answers.0');
        $this->post('/careers/developer', ['answers' => ['yes', 'Paris']])->assertSessionHasErrors('answers.1');
        $this->post('/careers/developer', ['answers' => ['yes', '']])->assertSessionHasNoErrors();
        $this->post('/careers/developer', ['answers' => ['yes']])->assertSessionHasErrors('cv');
        $a = JobApplication::sole();
        $this->assertSame([['question' => 'Do you drive?', 'kind' => 'yes_no', 'answer' => 'yes']], $a->answers);
        $this->assertSame(['Laravel', 'React'], $a->profile['skills']);
        $this->assertNotSame($me->fresh()->cv->path, $a->cv->path);

        $this->post('/applicant/cv', ['cv' => $this->cv('new.pdf')])->assertSessionHasNoErrors();
        $this->delete('/applicant/cv')->assertSessionHasNoErrors();
        $this->assertNull($me->fresh()->cv_id);
        Storage::disk('local')->assertExists($a->cv->path);
        $this->get("/applicant/files/{$a->cv_id}")->assertOk();
        $this->actingAs($this->hr)->get("/office/candidates/{$a->id}")->assertInertia(fn ($p) => $p->where('candidate.profile.city', 'Arusha')->where('candidate.answers.0.answer', 'yes'));
        $this->get('/office/applicants?search=laravel+arusha')->assertInertia(fn ($p) => $p->has('applicants.data', 1));
        $this->get('/office/applicants?search=laravel+mwanza')->assertInertia(fn ($p) => $p->has('applicants.data', 0));
    }

    public function test_an_applicant_sees_only_their_own_things_and_no_secrets(): void
    {
        $me = $this->applicant();
        $a = $this->apply($me);
        $interview = $this->interview($a);
        $a->notes()->create(['body' => 'SECRET note', 'user_id' => $this->hr->id]);
        $paper = $a->attach($this->cv('SECRET.pdf'), $this->hr->id);
        $offer = $this->offer($a, 'approved');
        $a->update(['status' => 'offer']);

        $page = $this->asApplicant($me->fresh())->get("/applicant/applications/{$a->id}")->assertOk()->assertDontSee('SECRET')->assertDontSee('Ask about the gap')->assertDontSee($this->hr->name)->assertDontSee($offer->number);
        $page->assertInertia(fn ($p) => $p->where('application.status', 'interview')->has('offers', 0)->has('interviews', 1)->where('canWithdraw', true));
        $this->get('/applicant')->assertOk()->assertDontSee($offer->number);
        $this->get('/applicant/export')->assertOk()->assertDontSee('SECRET')->assertDontSee($offer->number)->assertSee('Developer');
        $this->get("/applicant/files/{$paper->id}")->assertNotFound();
        $offer->update(['status' => 'sent', 'sent_at' => now()]);
        $this->get("/applicant/applications/{$a->id}")->assertInertia(fn ($p) => $p->where('application.status', 'offer')->where('offers.0.url', $offer->publicUrl())->where('canWithdraw', false));
        $a->update(['status' => 'rejected', 'closed_reason' => 'salary', 'closed_note' => 'SECRET reason', 'closed_at' => now()]);
        $this->get("/applicant/applications/{$a->id}")->assertDontSee('SECRET')->assertInertia(fn ($p) => $p->where('application.status', 'not_selected')->missing('application.closed_reason'));

        $this->asApplicant($this->applicant(['email' => 'other@example.com']));
        $this->get("/applicant/applications/{$a->id}")->assertNotFound();
        $this->get("/applicant/files/{$a->cv_id}")->assertNotFound();
        $this->post("/applicant/applications/{$a->id}/messages", ['body' => 'x'])->assertNotFound();
        $this->post("/applicant/applications/{$a->id}/withdraw")->assertNotFound();
        $this->post("/applicant/applications/{$a->id}/interviews/{$interview->id}", ['answer' => 'no'])->assertNotFound();
    }

    public function test_messages_go_both_ways(): void
    {
        $this->withMail();
        Notification::fake();
        $me = $this->applicant();
        $a = $this->apply($me);
        $this->post("/applicant/applications/{$a->id}/messages", ['body' => 'When is the interview?', 'file' => $this->cv('letter.pdf')])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->hr, OfficeNotification::class, fn ($n) => $n->title === 'Message from a candidate');
        $file = $a->messages()->sole()->attachments()->sole();
        $this->actingAs($this->person())->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->actingAs($this->hr)->get("/office/attachments/{$file->id}")->assertOk();
        $this->get("/office/candidates/{$a->id}")->assertInertia(fn ($p) => $p->where('messages.0.body', 'When is the interview?')->where('messages.0.read_at', null));
        $this->assertNotNull($a->messages()->sole()->read_at);
        $this->post("/office/candidates/{$a->id}/messages", ['body' => 'On Monday.'])->assertSessionHasNoErrors();
        Mail::assertQueued(CandidateMail::class, fn ($m) => $m->hasTo($me->email) && str_contains($m->text, 'On Monday.'));
        $this->asApplicant($me->fresh())->get('/applicant')->assertInertia(fn ($p) => $p->where('applicant.unread', 1)->where('applications.0.unread', 1));
        $this->get("/applicant/applications/{$a->id}")->assertInertia(fn ($p) => $p->where('messages.1.body', 'On Monday.')->missing('messages.1.user'));
        $this->get('/applicant')->assertInertia(fn ($p) => $p->where('applicant.unread', 0));
        $this->assertSame(0, Audit::where('subject_type', 'ApplicationMessage')->count());

        $byHand = JobApplication::create(['vacancy_id' => $this->vacancy->id, 'name' => 'N', 'email' => 'n@example.com', 'phone' => '1', 'status' => 'received']);
        $this->post("/office/candidates/{$byHand->id}/messages", ['body' => 'x']);
        $this->assertSame(0, $byHand->messages()->count());
    }

    public function test_an_interview_is_answered_until_it_begins(): void
    {
        $me = $this->applicant();
        $a = $this->apply($me);
        $i = $this->interview($a);
        $this->asApplicant($me->fresh());
        $url = "/applicant/applications/{$a->id}/interviews/{$i->id}";
        $this->post($url, ['answer' => 'other_time'])->assertSessionHasErrors('note');
        $this->post($url, ['answer' => 'yes'])->assertSessionHasNoErrors();
        $this->assertSame('yes', $i->fresh()->candidate_answer);
        $this->actingAs($this->hr);
        $form = ['kind' => 'video', 'starts_at' => $i->meeting->starts_at->toDateTimeString(), 'ends_at' => $i->meeting->ends_at->toDateTimeString(), 'attendee_ids' => [$this->hr->id], 'link' => 'https://meet.example.com/x'];
        $this->put("/office/interviews/{$i->id}", $form)->assertSessionHasNoErrors();
        $this->assertSame('yes', $i->fresh()->candidate_answer);
        // A new time needs a new answer.
        $this->put("/office/interviews/{$i->id}", [...$form, 'starts_at' => now()->addDays(2)->setTime(9, 0)->toDateTimeString(), 'ends_at' => now()->addDays(2)->setTime(10, 0)->toDateTimeString()])->assertSessionHasNoErrors();
        $this->assertNull($i->fresh()->candidate_answer);
        $this->travelTo(now()->addDays(3));
        $this->post($url, ['answer' => 'yes'])->assertSessionHasErrors('answer');
    }

    public function test_withdrawing_cancels_the_interview_but_waits_for_an_offer(): void
    {
        $me = $this->applicant();
        $a = $this->apply($me);
        $this->interview($a);
        $this->asApplicant($me->fresh());
        $offer = $this->offer($a, 'sent');
        $this->post("/applicant/applications/{$a->id}/withdraw")->assertSessionHasErrors('note');
        $offer->update(['status' => 'approved', 'sent_at' => null]);
        $this->post("/applicant/applications/{$a->id}/withdraw", ['note' => 'Found another job'])->assertSessionHasNoErrors();
        $this->assertSame(['withdrawn', 'Found another job', 'withdrawn'], [$a->fresh()->status, $a->fresh()->closed_note, $offer->fresh()->status]);
        $this->assertSame(0, $a->interviews()->count());
        $this->assertTrue($this->hr->notifications()->get()->contains(fn ($n) => $n->data['title'] === 'A candidate withdrew'));
        $this->post("/applicant/applications/{$a->id}/withdraw")->assertSessionHasErrors();
    }

    public function test_a_closed_account_takes_its_data_along(): void
    {
        $me = $this->applicant();
        $a = $this->apply($me);
        $path = $a->cv->path;
        $this->post('/applicant/cv', ['cv' => $this->cv()]);
        $hired = JobApplication::create(['vacancy_id' => Vacancy::create(['title' => 'Old', 'slug' => 'old', 'location' => 'Dar', 'type' => 'contract', 'body' => 'x'])->id, 'applicant_id' => $me->id, 'name' => 'Asha', 'email' => 'asha@example.com', 'phone' => '1', 'status' => 'hired']);
        $this->asApplicant($me->fresh());
        $this->delete('/applicant/account', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->delete('/applicant/account', ['current_password' => 'password'])->assertRedirect('/careers');
        $this->assertModelMissing($me);
        $this->assertModelMissing($a);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull($hired->fresh()->applicant_id);
        $this->assertStringNotContainsString('asha@example.com', Audit::where('subject_type', 'Applicant')->get()->toJson());
    }

    public function test_settings_need_the_password(): void
    {
        $this->withMail();
        $me = $this->applicant();
        $this->asApplicant($me);
        $this->put('/applicant/settings/email', ['email' => 'new@example.com', 'current_password' => 'no'])->assertSessionHasErrors('current_password');
        $this->put('/applicant/settings/email', ['email' => 'New@example.com', 'current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame(['new@example.com', null], [$me->fresh()->email, $me->fresh()->email_verified_at]);
        Mail::assertQueued(CandidateMail::class, fn ($m) => $m->hasTo('asha@example.com'));
        Mail::assertQueued(CandidateMail::class, fn ($m) => $m->hasTo('new@example.com') && str_contains((string) $m->link, '/applicant/verify/'));
        $this->put('/applicant/settings/password', ['current_password' => 'password', 'password' => 'another-Pass-22', 'password_confirmation' => 'another-Pass-22'])->assertSessionHasNoErrors();
        $this->put('/applicant/settings/alerts', ['job_alerts' => true])->assertSessionHasNoErrors();
        $this->assertTrue($me->fresh()->job_alerts);
    }

    public function test_new_jobs_are_sent_once_to_those_who_asked(): void
    {
        $me = $this->applicant(['job_alerts' => true]);
        $this->applicant(['email' => 'no@example.com']);
        $this->applicant(['email' => 'unproved@example.com', 'job_alerts' => true, 'email_verified_at' => null]);
        $this->artisan('office:remind daily');
        $this->assertNull($this->vacancy->fresh()->alerted_at);
        $this->withMail();
        $this->artisan('office:remind daily');
        $this->artisan('office:remind daily');
        Mail::assertQueued(CandidateMail::class, 1);
        Mail::assertQueued(CandidateMail::class, fn ($m) => $m->hasTo($me->email) && str_contains((string) $m->link, '/careers/developer'));
        $stop = URL::signedRoute('applicant.stop', ['applicant' => $me->id]);
        $this->get($stop.'0')->assertForbidden();
        $this->get($stop)->assertOk();
        $this->assertTrue($me->fresh()->job_alerts);
        $this->post($stop);
        $this->assertFalse($me->fresh()->job_alerts);
    }

    public function test_recruiters_write_questions_and_invite(): void
    {
        $this->withMail();
        $this->actingAs($this->hr);
        $url = "/office/vacancies/{$this->vacancy->id}/questions";
        $this->put($url, ['questions' => [['text' => 'City?', 'kind' => 'choice', 'required' => true, 'options' => ['Dar', ' Dar ']]]])->assertSessionHasErrors('questions.0.options');
        $this->put($url, ['questions' => [['text' => 'City?', 'kind' => 'choice', 'required' => true, 'options' => ['Dar', 'Mbeya']], ['text' => 'Why?', 'kind' => 'long', 'required' => false, 'options' => []]]])->assertSessionHasNoErrors();
        $this->get('/careers/developer')->assertInertia(fn ($p) => $p->has('vacancy.questions', 2)->where('vacancy.questions.0.options.1', 'Mbeya'));
        $me = $this->applicant();
        $this->get("/office/applicants/{$me->id}")->assertInertia(fn ($p) => $p->has('vacancies', 1)->missing('applicant.password'));
        $this->post("/office/applicants/{$me->id}/invite", ['vacancy_id' => $this->vacancy->id, 'message' => 'Please come'])->assertSessionHasNoErrors();
        Mail::assertQueued(CandidateMail::class, fn ($m) => $m->hasTo($me->email) && str_contains($m->text, 'Please come'));
        $this->delete("/office/applicants/{$me->id}")->assertRedirect('/office/applicants');
        $this->assertModelMissing($me);
    }
}
