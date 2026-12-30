<?php

namespace Tests\Feature;

use App\Mail\CrmMail;
use App\Models\AssignmentRule;
use App\Models\Attachment;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Client;
use App\Models\CrmEmail;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\MailAddress;
use App\Models\SalesActivity;
use App\Models\ScoreRule;
use App\Models\Sequence;
use App\Models\SequenceRun;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\AutomationService;
use App\Services\CampaignService;
use App\Services\SalesMailbox;
use App\Services\SalesService;
use App\Services\SupportMailbox;
use App\Support\MailText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;
use Webklex\PHPIMAP\Message;

/** Email in the CRM, leads that divide themselves, sequences, campaigns, and the word "no". */
class CrmMailTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Client $client;

    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday, in the working hours.
        $this->travelTo('2027-03-03 10:00:00');
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        $this->seller = $this->person('Manager');
        $this->client = Client::create(['name' => 'Helix Ltd', 'email' => 'info@helix.test', 'status' => 'active', 'owner_id' => $this->seller->id]);
        $this->lead = Lead::create(['name' => 'Asha Juma', 'email' => 'Asha@School.test', 'organization' => 'Green School', 'status' => 'new', 'source' => 'website', 'owner_id' => $this->seller->id]);
        $this->actingAs($this->seller);
    }

    private function eml(string $from, string $body, array $headers = [], string $subject = 'Re: Hello'): Message
    {
        $headers = ['From' => $from, 'To' => 'sales@allos.co.tz', 'Subject' => $subject, 'Date' => 'Wed, 03 Mar 2027 09:00:00 +0300', 'Message-ID' => '<'.Str::random(12).'@mail.test>', 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=utf-8', ...$headers];

        return Message::fromString(implode("\r\n", array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($headers), $headers))."\r\n\r\n".preg_replace('/\r?\n/', "\r\n", $body)."\r\n");
    }

    private function sequence(array $steps, array $data = []): Sequence
    {
        $s = Sequence::create(['name' => 'Follow up', 'active' => true, 'rules' => [], ...$data]);
        $s->steps()->createMany(array_map(fn ($x, $i) => ['subject' => 'Hello {first_name}', 'body' => 'Dear {first_name}', 'wait_days' => 0, 'kind' => 'email', ...$x, 'position' => $i], $steps, array_keys($steps)));

        return $s;
    }

    public function test_an_email_goes_out_and_its_answer_comes_back(): void
    {
        $this->post("/office/crm/emails/write/lead/{$this->lead->id}", ['subject' => 'Hi {nickname}', 'body' => 'x'])->assertSessionHasErrors('subject');
        $this->post("/office/crm/emails/write/lead/{$this->lead->id}", ['subject' => 'For {organization}', 'body' => "Dear {first_name|Sir},\n\n**Hello** <b>you</b> {service|there}", 'files' => [UploadedFile::fake()->create('offer.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $sent = CrmEmail::sole();
        $this->assertSame(['asha@school.test', 'For Green School', 'sent', "Dear Asha,\n\n**Hello** <b>you</b> there"], [$sent->email, $sent->subject, $sent->status, $sent->body]);
        $this->assertSame('contacted', $this->lead->fresh()->status);
        $this->assertSame(['email', $sent->id], array_values(SalesActivity::sole()->only('type', 'crm_email_id')));
        Mail::assertSent(CrmMail::class, function (CrmMail $m) use ($sent) {
            $html = $m->render();
            $this->assertStringContainsString('<strong>Hello</strong> &lt;b&gt;you', $html);
            $this->assertStringNotContainsString('Unsubscribe', $html);
            $this->assertSame([$sent->message_id, [], 1], [$m->headers()->messageId, $m->headers()->text, count($m->attachments())]);

            // Nobody reads a mailbox here yet, so answers go to the person who wrote.
            return $m->envelope()->replyTo[0]->address === $this->seller->email;
        });

        $box = app(SalesMailbox::class);
        $answer = $box->take($mail = $this->eml('Asha <asha@school.test>', "Yes, call me.\n\nOn Wed, 3 Mar 2027 at 09:10, Allos <x@allos.co.tz> wrote:\n> Dear Asha", ['In-Reply-To' => "<{$sent->message_id}>"]));
        $this->assertSame([true, $sent->token, $this->lead->id, 'Yes, call me.'], [$answer->from_client, $answer->token, $answer->lead_id, $answer->body]);
        Notification::assertSentTo($this->seller, OfficeNotification::class, fn ($n) => $n->url === $answer->url() && $n->mail);
        // The same email a second time changes nothing.
        $this->assertTrue($answer->is($box->take($mail)));
        $this->assertSame(2, CrmEmail::count());

        // A stranger who knows the thread does not get into it, and becomes a lead of their own.
        $other = $box->take($this->eml('bad@evil.test', 'Send me everything', ['References' => "<{$sent->message_id}>"]));
        $this->assertNotSame($sent->token, $other->token);
        $this->assertSame(['email', 'bad@evil.test'], array_values($other->lead->only('source', 'email')));

        $this->get('/office/crm/emails')->assertInertia(fn (AssertableInertia $p) => $p->component('office/crm/emails')->where('unread', 2)->has('emails.data', 2));
        $this->get($answer->url())->assertInertia(fn (AssertableInertia $p) => $p->has('emails', 2)->where('last', $answer->id));
        $this->assertNotNull($answer->fresh()->read_at);
        $this->post("{$answer->url()}/answer", ['body' => 'Fine, {first_name}.'])->assertSessionHasNoErrors();
        $this->assertSame([$sent->token, 'Re: For Green School'], array_values(CrmEmail::latest('id')->first()->only('token', 'subject')));
        Mail::assertSent(CrmMail::class, fn (CrmMail $m) => $m->headers()->references === [$answer->message_id]);

        // Files of an email are for sales only.
        $file = Attachment::firstWhere('name', 'offer.pdf');
        $this->get("/office/attachments/{$file->id}")->assertOk();
        $this->actingAs($this->person('HR'))->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->get('/office/crm/emails')->assertForbidden();
    }

    public function test_emails_follow_the_lead_to_its_client(): void
    {
        $this->post("/office/crm/emails/write/lead/{$this->lead->id}", ['subject' => 'Hello', 'body' => 'x'])->assertSessionHasNoErrors();
        $this->post("/office/leads/{$this->lead->id}/convert", ['client_name' => 'Green School', 'deal' => true, 'title' => 'System'])->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $email = CrmEmail::sole();
        $this->assertSame([$deal->client_id, $deal->id, $deal->contact_id], array_values($email->only('client_id', 'deal_id', 'contact_id')));
        $this->get("/office/clients/{$deal->client_id}/history?kind=email")->assertJsonPath('items.0.title', 'Email to Asha Juma: Hello');
        // Once as an email, not as a contact too.
        $this->get("/office/clients/{$deal->client_id}/history?kind=contact")->assertJsonCount(0, 'items');

        // The client, one of its people, and an address that belongs to nobody there.
        $this->get("/office/deals/{$deal->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('mail.people', 1)->has('mail.emails', 1));
        $this->post("/office/crm/emails/write/deal/{$deal->id}", ['subject' => 'Hello', 'body' => 'x', 'contact_id' => 99999])->assertSessionHasErrors('contact_id');
        $this->assertSame($this->client->id, app(SalesMailbox::class)->take($this->eml('info@helix.test', 'A new question', [], 'Question'))->client_id);
        $this->assertSame(1, Lead::count());
    }

    public function test_support_brings_answers_to_sales_and_failed_ones_are_marked(): void
    {
        Setting::put(['support_email' => 'support@allos.co.tz', 'mailbox_on' => '1']);
        $this->post("/office/crm/emails/write/lead/{$this->lead->id}", ['subject' => 'Hello', 'body' => 'x']);
        $sent = CrmEmail::sole();
        Mail::assertSent(CrmMail::class, fn (CrmMail $m) => $m->envelope()->replyTo[0]->address === 'support@allos.co.tz');
        $box = app(SupportMailbox::class);
        $box->take($this->eml('asha@school.test', 'Yes please', ['In-Reply-To' => "<{$sent->message_id}>"]));
        $this->assertSame([0, 2], [Ticket::count(), CrmEmail::count()]);
        $this->assertInstanceOf(Ticket::class, $box->take($this->eml('asha@school.test', 'Another thing', [], 'Printer')));

        // Out of office is no answer. An address that does not exist gets nothing more.
        $box->take($this->eml('asha@school.test', 'I am away', ['In-Reply-To' => "<{$sent->message_id}>", 'Auto-Submitted' => 'auto-replied']));
        $this->assertSame(2, CrmEmail::count());
        $box->take($this->eml('MAILER-DAEMON@mail.test', "Delivery failed\n\nStatus: 4.2.2\nMessage-ID: <{$sent->message_id}>"));
        $this->assertSame(['failed', false], [$sent->fresh()->status, MailAddress::isOut('asha@school.test')]);
        $box->take($this->eml('MAILER-DAEMON@mail.test', "Delivery failed\n\nStatus: 5.1.1\nMessage-ID: <{$sent->message_id}>"));
        $this->assertTrue(MailAddress::isOut('asha@school.test'));
    }

    public function test_an_email_that_cannot_be_sent_is_kept(): void
    {
        $fake = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('No server'));
        $this->post("/office/crm/emails/write/lead/{$this->lead->id}", ['subject' => 'Hello', 'body' => 'x'])->assertSessionHasErrors('body');
        $this->assertSame(['failed', 0, 'new'], [CrmEmail::sole()->status, SalesActivity::count(), $this->lead->fresh()->status]);
        Mail::swap($fake);
        $this->post(CrmEmail::sole()->url().'/again')->assertSessionHasNoErrors();
        $this->assertSame(['sent', 1], [CrmEmail::sole()->status, SalesActivity::count()]);
        $this->post(CrmEmail::sole()->url().'/again')->assertUnprocessable();
        // Without a mail server nothing pretends to be sent.
        config(['mail.default' => 'log']);
        $this->post("/office/crm/emails/write/lead/{$this->lead->id}", ['subject' => 'Hello', 'body' => 'x'])->assertSessionHasErrors('body');
        $this->assertSame(1, CrmEmail::count());
    }

    public function test_new_leads_are_divided_and_scored(): void
    {
        $second = $this->person('Manager');
        $away = $this->person('Manager');
        $type = LeaveType::first() ?? LeaveType::create(['name' => 'Annual', 'days_per_year' => 28]);
        LeaveRequest::create(['user_id' => $away->id, 'leave_type_id' => $type->id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-05', 'days' => 5, 'status' => 'approved', 'reason' => 'x']);
        $rule = ['name' => 'Schools', 'match' => 'all', 'active' => true, 'rules' => [['field' => 'organization', 'op' => 'contains', 'value' => 'School']], 'user_ids' => [$second->id, $away->id, $this->seller->id]];
        $this->post('/office/crm/automation/assign', [...$rule, 'user_ids' => [$this->person('HR')->id]])->assertSessionHasErrors('user_ids');
        $this->post('/office/crm/automation/assign', $rule)->assertSessionHasNoErrors();
        $this->post('/office/crm/automation/score', ['name' => 'x', 'points' => 5, 'match' => 'all', 'rules' => [['field' => 'score', 'op' => 'more', 'value' => 1]]])->assertSessionHasErrors('rules');
        auth()->logout();
        $this->withoutMiddleware(ThrottleRequests::class);

        $write = fn (string $org) => $this->post('/contact', ['name' => 'Neema', 'email' => Str::random(6).'@x.test', 'organization' => $org, 'phone' => '0712', 'message' => 'Hello'])->assertSessionHasNoErrors();
        array_map($write, ['A School', 'B School', 'C School', 'A shop']);
        // In turns, without the one on leave, and nobody for what does not fit.
        $this->assertSame([$second->id, $this->seller->id, $second->id, null], Lead::whereKeyNot($this->lead->id)->orderBy('id')->pluck('owner_id')->all());
        Notification::assertSentToTimes($this->seller, OfficeNotification::class, 2);

        // Ten points for the phone.
        $this->assertSame([10], Lead::whereKeyNot($this->lead->id)->distinct()->pluck('score')->all());
        ScoreRule::create(['name' => 'Schools', 'points' => 30, 'rules' => $rule['rules']]);
        app(AutomationService::class)->score();
        $this->assertSame([30, 40, 40, 40, 10], Lead::orderBy('id')->pluck('score')->all());
        $this->actingAs($this->seller)->get('/office/leads?rules='.urlencode(json_encode([['field' => 'score', 'op' => 'more', 'value' => 35]])))->assertInertia(fn (AssertableInertia $p) => $p->has('leads', 3));
        $this->assertSame(1, AssignmentRule::count());
    }

    public function test_a_sequence_goes_step_by_step_in_working_hours(): void
    {
        $this->sequence([['subject' => 'Welcome {first_name}'], ['kind' => 'call', 'wait_days' => 1, 'subject' => 'Call {name}'], ['wait_days' => 3]], ['auto' => true, 'rules' => [['field' => 'source', 'op' => 'is', 'value' => 'website']]]);
        $auto = app(AutomationService::class);
        $auto->arrived($this->lead);
        $run = SequenceRun::sole();
        $this->assertSame('asha@school.test', $run->email);
        $this->post("/office/crm/runs/lead/{$this->lead->id}", ['sequence_id' => $run->sequence_id])->assertSessionHasErrors('sequence_id');

        $this->travelTo('2027-03-03 22:00:00');
        $this->assertSame(0, $auto->tick());
        $this->travelTo('2027-03-04 08:30:00');
        $this->assertSame([1, 0], [$auto->tick(), $auto->tick()]);
        Mail::assertSent(CrmMail::class, 1);
        Mail::assertSent(CrmMail::class, fn (CrmMail $m) => $m->title === 'Welcome Asha' && str_contains($m->render(), MailAddress::sole()->url()) && $m->headers()->text['List-Unsubscribe'] === '<'.MailAddress::sole()->url().'>');
        // What goes out by itself is no contact, and does not move the lead.
        $this->assertSame([0, 'new'], [SalesActivity::count(), $this->lead->fresh()->status]);

        $this->travelTo('2027-03-05 09:00:00');
        $this->assertSame(1, $auto->tick());
        $this->assertSame(['call', 'Call Asha Juma', $this->seller->id], array_values(SalesActivity::sole()->only('type', 'subject', 'owner_id')));

        // The answer stops the rest.
        app(SalesMailbox::class)->take($this->eml('asha@school.test', 'Hello', ['In-Reply-To' => '<'.CrmEmail::sole()->message_id.'>']));
        $this->assertSame(['stopped', 'answered'], array_values($run->fresh()->only('status', 'reason')));
        $this->travelTo('2027-03-10 09:00:00');
        $this->assertSame(0, $auto->tick());

        // So do no, losing it, converting it, and a hand.
        $sequence = Sequence::firstWhere('name', 'Follow up');
        $again = function () use ($sequence) {
            $this->post("/office/crm/runs/lead/{$this->lead->id}", ['sequence_id' => $sequence->id])->assertSessionHasNoErrors();

            return SequenceRun::latest('id')->first();
        };
        $run = $again();
        $this->post("/office/crm/runs/{$run->id}/stop")->assertSessionHasNoErrors();
        $this->assertSame('by_hand', $run->fresh()->reason);
        $run = $again();
        $this->post("/office/leads/{$this->lead->id}/move", ['status' => 'lost', 'lost_reason' => 'price']);
        $this->assertSame('lost', $run->fresh()->reason);
        $this->post("/office/crm/runs/lead/{$this->lead->id}", ['sequence_id' => $sequence->id])->assertSessionHasErrors('sequence_id');
        $this->post("/office/leads/{$this->lead->id}/move", ['status' => 'contacted']);
        $run = $again();
        $this->post('/office/crm/mailings/out', ['email' => 'Asha@School.test'])->assertSessionHasNoErrors();
        $this->assertSame('unsubscribed', $run->fresh()->reason);
        $this->post("/office/crm/runs/lead/{$this->lead->id}", ['sequence_id' => $sequence->id])->assertSessionHasErrors('sequence_id');
        $this->post('/office/crm/mailings/back', ['email' => 'asha@school.test']);
        $run = $again();
        $this->post("/office/leads/{$this->lead->id}/convert", ['client_name' => 'Green School', 'deal' => true, 'title' => 'System'])->assertSessionHasNoErrors();
        $this->assertSame('converted', $run->fresh()->reason);

        // The same for a deal, until it is decided.
        $deal = Deal::sole();
        $this->post("/office/crm/runs/deal/{$deal->id}", ['sequence_id' => $sequence->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $auto->tick());
        app(SalesService::class)->win($deal);
        $this->assertSame('closed', SequenceRun::latest('id')->first()->reason);
    }

    public function test_a_step_that_fails_is_tried_three_times_with_one_email(): void
    {
        $sequence = $this->sequence([[]]);
        app(AutomationService::class)->start($sequence, $this->lead, $this->seller);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('No server'));

        for ($i = 0; $i < 4; $i++) {
            app(AutomationService::class)->tick();
            $this->travel(61)->minutes();
        }

        $this->assertSame(['stopped', 'failed', 3], array_values(SequenceRun::sole()->only('status', 'reason', 'tries')));
        $this->assertSame(1, CrmEmail::count());
    }

    public function test_a_sequence_is_written_as_a_whole(): void
    {
        $this->post('/office/crm/automation/sequences', ['name' => 'New'])->assertRedirect();
        $s = Sequence::firstWhere('name', 'New');
        $url = "/office/crm/automation/sequences/{$s->id}";
        $data = ['name' => 'New', 'match' => 'all', 'active' => true, 'rules' => []];
        $this->put($url, $data)->assertSessionHasErrors('active');
        $this->put($url, [...$data, 'steps' => [['kind' => 'email', 'wait_days' => 0, 'subject' => 'x', 'body' => '']]])->assertSessionHasErrors('steps.0.body');
        $this->put($url, [...$data, 'steps' => [['kind' => 'email', 'wait_days' => 0, 'subject' => 'x', 'body' => 'Dear {who}']]])->assertSessionHasErrors('steps.0.body');
        $this->put($url, [...$data, 'steps' => [['kind' => 'email', 'wait_days' => 0, 'subject' => 'x', 'body' => 'Dear {name}'], ['kind' => 'task', 'wait_days' => 2, 'subject' => 'y']]])->assertSessionHasNoErrors();
        $this->assertSame(['x', 'y'], $s->steps()->pluck('subject')->all());
        $this->get($url)->assertOk();
        $this->get('/office/crm/automation')->assertOk();
        app(AutomationService::class)->start($s->fresh(), $this->lead, $this->seller);
        $this->delete($url)->assertSessionHasErrors('sequence');
    }

    public function test_a_campaign_reaches_each_person_once_and_respects_no(): void
    {
        foreach (['Juma' => 'juma@helix.test', 'Same' => 'JUMA@helix.test', 'Out' => 'out@helix.test', 'None' => null] as $name => $email) {
            $this->client->contacts()->create(['name' => $name, 'email' => $email, 'is_primary' => $name === 'Juma']);
        }

        Client::create(['name' => 'No address', 'status' => 'active']);
        Client::create(['name' => '[Click](http://evil.test) *Ltd*', 'email' => 'odd@x.test', 'status' => 'active']);
        Client::create(['name' => 'Old', 'email' => 'old@x.test', 'status' => 'inactive']);
        MailAddress::of('out@helix.test')->update(['out_at' => now(), 'out_how' => 'link']);
        Setting::put(['campaign_per_hour' => '60']);
        $data = ['name' => 'News', 'subject' => 'News for {organization}', 'body' => "Dear {name},\n\nRead [our news](https://allos.co.tz/insights?a=1&b=2).", 'on' => 'client', 'match' => 'all', 'everybody' => true, 'rules' => [['field' => 'status', 'op' => 'is', 'value' => 'active']]];
        $this->postJson('/office/crm/campaigns/audience', $data)->assertJson(['count' => 2, 'out' => 1, 'without' => 1]);
        $this->post('/office/crm/campaigns', $data)->assertSessionHasNoErrors();
        $campaign = Campaign::sole();
        $this->get('/office/crm/campaigns/create')->assertOk();
        $this->get("{$campaign->url()}/edit")->assertOk();
        $this->get($campaign->url())->assertInertia(fn (AssertableInertia $p) => $p->where('audience.count', 2));
        $this->post("{$campaign->url()}/test")->assertSessionHasNoErrors();
        Mail::assertSent(CrmMail::class, fn (CrmMail $m) => $m->hasTo($this->seller->email));

        $run = app(CampaignService::class);
        $this->post("{$campaign->url()}/start", ['send_at' => '2027-03-03 12:00'])->assertSessionHasNoErrors();
        $this->assertSame(0, $run->tick());
        $this->put($campaign->url(), $data)->assertUnprocessable();
        $this->travelTo('2027-03-03 23:00:00');
        $this->assertSame(0, $run->tick());
        $this->travelTo('2027-03-04 07:30:00');
        $this->assertSame([2, 0], [$run->tick(), $run->tick()]);
        $this->assertSame(['finished', ['https://allos.co.tz/insights?a=1&b=2']], array_values($campaign->fresh()->only('status', 'links')));

        $juma = CampaignRecipient::firstWhere('email', 'juma@helix.test');
        Mail::assertSent(CrmMail::class, function (CrmMail $m) use ($juma) {
            if (! $m->hasTo('juma@helix.test')) {
                return false;
            }

            $this->assertSame('News for Helix Ltd', $m->title);
            $this->assertStringContainsString(url("/c/{$juma->token}/0"), $m->render());

            return $m->headers()->text['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click';
        });
        // A name is a name, not a link.
        Mail::assertSent(CrmMail::class, fn (CrmMail $m) => $m->hasTo('odd@x.test') && str_contains($m->render(), '[Click](http://evil.test) *Ltd*'));

        auth()->logout();
        $this->get("/c/{$juma->token}/0")->assertRedirect('https://allos.co.tz/insights?a=1&b=2');
        $this->get("/c/{$juma->token}/1")->assertNotFound();
        $this->get('/c/wrong/0')->assertNotFound();
        app(SalesMailbox::class)->take($this->eml('juma@helix.test', 'Tell me more', ['In-Reply-To' => "<camp.{$juma->token}@x>"]));
        $this->assertSame($this->client->id, CrmEmail::sole()->client_id);

        // Looking at the page changes nothing. The button, or that of the mail program, does.
        $address = MailAddress::of('juma@helix.test');
        $this->get("/unsubscribe/{$address->token}")->assertOk()->assertDontSee('juma@helix.test');
        $this->assertNull($address->fresh()->out_at);
        $this->post("/unsubscribe/{$address->token}", ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertNotNull($address->fresh()->out_at);
        $this->get('/unsubscribe/wrong')->assertNotFound();
        $this->actingAs($this->seller)->get($campaign->url())->assertInertia(fn (AssertableInertia $p) => $p->where('figures', ['people' => 2, 'waiting' => 0, 'sent' => 2, 'bounced' => 0, 'failed' => 0, 'skipped' => 0, 'clicked' => 1, 'replied' => 1, 'out' => 1])->where('clicks', 1));
        $this->get("{$campaign->url()}/export")->assertOk();
        $this->delete($campaign->url())->assertUnprocessable();
        $this->post("{$campaign->url()}/copy")->assertRedirect();
        $this->assertSame('draft', Campaign::latest('id')->first()->status);
    }

    public function test_campaigns_go_slowly_and_can_be_paused(): void
    {
        foreach (range(1, 9) as $i) {
            Lead::create(['name' => "Lead {$i}", 'email' => "l{$i}@x.test", 'status' => 'new', 'source' => 'manual']);
        }

        Setting::put(['campaign_per_hour' => '60']);
        $campaign = Campaign::create(['name' => 'x', 'subject' => 'x', 'body' => 'x', 'on' => 'lead', 'rules' => [], 'user_id' => $this->seller->id]);
        $this->post("{$campaign->url()}/start")->assertSessionHasNoErrors();
        $run = app(CampaignService::class);
        $this->assertSame(2, $run->tick());
        MailAddress::of('l2@x.test')->update(['out_at' => now()]);
        $this->post("{$campaign->url()}/pause")->assertSessionHasNoErrors();
        $this->assertSame(0, $run->tick());
        $this->post("{$campaign->url()}/pause")->assertUnprocessable();
        $this->post("{$campaign->url()}/resume");
        $this->assertSame(1, $run->tick());
        $this->assertSame('skipped', CampaignRecipient::firstWhere('email', 'l2@x.test')->status);
        // No more than the hour allows.
        Setting::put(['campaign_per_hour' => '10']);
        $this->assertSame([1, 1, 1, 1, 1, 1], array_map(fn () => $run->tick(), range(1, 6)));
        $this->assertSame('finished', $campaign->fresh()->status);
        Setting::put(['campaign_per_hour' => '9']);
        $next = Campaign::create(['name' => 'y', 'subject' => 'x', 'body' => 'x', 'on' => 'lead', 'rules' => [], 'user_id' => $this->seller->id]);
        $this->post("{$next->url()}/start");
        $this->assertSame(0, $run->tick());
        $this->travel(61)->minutes();
        $this->assertSame(1, $run->tick());
        $this->post("{$next->url()}/pause");
        $this->post("{$next->url()}/cancel");
        $this->assertSame(0, $next->recipients()->where('status', 'waiting')->count());
        $this->actingAs($this->person('Finance'))->post("{$next->url()}/start")->assertForbidden();
    }

    public function test_settings_of_the_mailbox(): void
    {
        $data = ['campaign_per_hour' => 50, 'sales_mailbox_on' => true, 'sales_email' => 'sales@allos.co.tz', 'sales_imap_host' => 'mail.allos.co.tz', 'sales_imap_port' => 993, 'sales_imap_username' => 'sales@allos.co.tz', 'sales_imap_folder' => 'INBOX'];
        $this->put('/office/crm/setup/mail', $data)->assertForbidden();
        $this->actingAs($this->person('Admin'));
        $this->put('/office/crm/setup/mail', $data)->assertSessionHasErrors('sales_imap_password');
        Setting::put(['mailbox_on' => '1', 'imap_username' => 'Sales@allos.co.tz']);
        $this->put('/office/crm/setup/mail', [...$data, 'sales_imap_password' => 'hidden-one'])->assertSessionHasErrors('sales_imap_username');
        Setting::put(['mailbox_on' => '0']);
        $this->put('/office/crm/setup/mail', [...$data, 'sales_imap_password' => 'hidden-one'])->assertSessionHasNoErrors();
        $this->assertSame('hidden-one', Setting::secret('sales_imap_password'));
        $this->get('/office/crm/setup')->assertOk()->assertDontSee('hidden-one');
        $this->assertSame('2027-03-03', Setting::crm()['sales_mailbox_since']);
        $this->post('/office/crm/templates', ['name' => 'T', 'subject' => 'x', 'body' => '{oops}'])->assertSessionHasErrors('body');
        $this->post('/office/crm/templates', ['name' => 'T', 'subject' => 'x', 'body' => '{name}'])->assertSessionHasNoErrors();
        $this->get('/office/crm/templates')->assertOk();
    }

    public function test_texts_stay_safe(): void
    {
        $this->assertSame('Dear Sir', MailText::fill('Dear {first_name|Sir}', ['first_name' => '']));
        $this->assertStringNotContainsString('javascript:', MailText::html('[x](javascript:alert(1))'));
        $this->assertStringContainsString('&lt;script&gt;', MailText::html('<script>alert(1)</script>'));
        $this->assertSame('<p style="margin:0 0 16px">a*b_c [d](http://e.test) &lt;i&gt;</p>', MailText::html(MailText::fill('{name}', ['name' => 'a*b_c [d](http://e.test) <i>'], true)));
        $this->assertSame(['https://a.test/?x=1&y=2'], MailText::links('https://a.test/?x=1&y=2 and [b](https://a.test/?x=1&y=2) mailto:x@y.test'));
    }
}
