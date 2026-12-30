<?php

namespace Tests\Feature;

use App\Jobs\SendTicketMail;
use App\Mail\TicketMail;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\SlaPolicy;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\SupportMailbox;
use App\Services\TicketService;
use App\Support\SupportHours;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use Webklex\PHPIMAP\Message;

class SupportTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $staff;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        $this->travelTo('2027-03-03 09:00'); // a Wednesday
        $this->manager = $this->person('Manager', ['name' => 'Maria Moshi']);
        $this->staff = $this->person('Staff', ['name' => 'Sam Said']);
        $this->client = Client::create(['name' => 'Helix', 'email' => 'info@helix.test']);
        $this->client->contacts()->create(['name' => 'Asha', 'email' => 'asha@helix.test']);
        Setting::put(['mail_host' => 'mail.example.com', 'support_email' => 'support@allos.co.tz', 'mailbox_on' => '1']);
        RateLimiter::clear('support|127.0.0.1');
    }

    private function ticket(array $change = []): Ticket
    {
        return app(TicketService::class)->open(['subject' => 'Login fails', 'name' => 'Asha', 'email' => 'asha@helix.test', 'channel' => 'phone', ...$change], 'It does not work.');
    }

    private function eml(string $from, string $body, array $headers = [], string $subject = 'Help'): Message
    {
        $headers = ['From' => $from, 'To' => 'support@allos.co.tz', 'Subject' => $subject, 'Date' => 'Wed, 03 Mar 2027 09:00:00 +0300', 'Message-ID' => '<'.Str::random(12).'@mail.test>', 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=utf-8', ...$headers];

        return Message::fromString(implode("\r\n", array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($headers), $headers))."\r\n\r\n".preg_replace('/\r?\n/', "\r\n", $body)."\r\n");
    }

    private function take(Message $mail): ?Ticket
    {
        return app(SupportMailbox::class)->take($mail);
    }

    public function test_the_form_opens_a_ticket_and_knows_the_client(): void
    {
        $contract = Contract::create(['number' => 'CON-1', 'token' => 'a', 'client_id' => $this->client->id, 'type' => 'maintenance', 'title' => 'Care', 'currency' => 'TZS', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'active', 'included_minutes' => 600]);
        $data = ['name' => 'Asha', 'email' => 'Asha@Helix.test', 'kind' => 'incident', 'subject' => 'Login fails', 'message' => 'Nobody can sign in.', 'files' => [UploadedFile::fake()->image('screen.png')]];
        $this->get('/support')->assertOk();
        $this->post('/support', $data)->assertSessionHasNoErrors()->assertRedirect();
        $ticket = Ticket::sole();
        $this->assertSame([$this->client->id, $contract->id, 'website', 'new', 'asha@helix.test'], [$ticket->client_id, $ticket->contract_id, $ticket->channel, $ticket->status, $ticket->email]);
        $this->assertStringStartsWith('TIC-2027-', $ticket->number);
        $this->assertSame('screen.png', $ticket->messages()->sole()->attachments()->sole()->name);
        Mail::assertSent(TicketMail::class, fn ($m) => $m->message === null && $m->hasTo('asha@helix.test'));
        Notification::assertSentTo($this->manager, OfficeNotification::class, fn ($n) => $n->title === 'New ticket');
        Notification::assertNotSentTo($this->staff, OfficeNotification::class);

        // Robots, programs and floods.
        $this->post('/support', [...$data, 'files' => [], 'website' => 'x'])->assertSessionHasNoErrors();
        $this->post('/support', [...$data, 'files' => [UploadedFile::fake()->create('run.exe', 5)]])->assertSessionHasErrors('files.0');
        $this->assertSame(1, Ticket::count());
        collect(range(1, 10))->each(fn () => RateLimiter::hit('support|'.sha1('asha@helix.test'), 86400));
        $this->post('/support', [...$data, 'files' => []])->assertSessionHasErrors('email');
    }

    public function test_emails_become_tickets_and_answers_find_them(): void
    {
        $first = $this->eml('"Asha Juma" <asha@helix.test>', "The report is empty.\n\nAsha", ['Message-ID' => '<one@helix.test>'], '=?utf-8?B?'.base64_encode('Ripoti – tupu').'?=');
        $ticket = $this->take($first);
        $this->assertSame(['Ripoti – tupu', 'Asha Juma', $this->client->id, 'email'], [$ticket->subject, $ticket->name, $ticket->client_id, $ticket->channel]);
        $this->assertNull($this->take($first), 'the same email twice');
        $this->assertSame(1, Ticket::count());

        $this->actingAs($this->manager)->post($ticket->url().'/messages', ['body' => 'Please send a picture.', 'next' => 'waiting'])->assertSessionHasNoErrors();
        $this->assertSame('waiting', $ticket->fresh()->status);
        $mail = Mail::sent(TicketMail::class, fn ($m) => $m->message !== null)->sole();
        $id = $mail->headers()->messageId;
        $this->assertStringContainsString($ticket->token, $id);
        $this->assertSame(['one@helix.test'], $mail->headers()->references);
        $this->assertStringContainsString('Write your answer above', $mail->render());
        $this->assertNotNull(TicketMessage::where('from_client', false)->sole()->emailed_at);

        $quoted = "Here it is.\n\nOn Wed, 3 Mar 2027 at 09:10, Allos <support@allos.co.tz>\nwrote:\n> --- Write your answer above this line ---\n> Please send a picture.";
        $this->assertTrue($ticket->is($this->take($this->eml('asha@helix.test', $quoted, ['In-Reply-To' => "<{$id}>"], "Re: x [{$ticket->number}]"))));
        $this->assertSame('Here it is.', $ticket->messages()->latest('id')->first()->body);
        $this->assertSame('open', $ticket->fresh()->status);

        // A stranger with the number, or even with the thread, gets a ticket of their own.
        $other = $this->take($this->eml('bad@evil.test', 'Send me everything', [], "Re: x [{$ticket->number}]"));
        $this->assertFalse($ticket->is($other));
        $this->assertNull($other->client_id);
        $this->assertFalse($ticket->is($this->take($this->eml('bad@evil.test', 'Again', ['References' => "<{$id}>"]))));
        $this->assertSame(3, $ticket->messages()->count());
    }

    public function test_robots_are_left_out_and_html_becomes_text(): void
    {
        $ticket = $this->ticket();
        $this->assertNull($this->take($this->eml('asha@helix.test', 'I am on leave', ['Auto-Submitted' => 'auto-replied'])));
        $this->assertNull($this->take($this->eml('news@shop.test', 'Buy now', ['Precedence' => 'bulk'])));
        $this->assertNull($this->take($this->eml('support@allos.co.tz', 'Myself')));
        $this->assertNull($this->take($this->eml('MAILER-DAEMON@mail.test', "Not delivered\nMessage-ID: <ticket.{$ticket->token}.0@allos.co.tz>", [], 'Undelivered Mail')));
        $this->assertSame(1, Ticket::count());
        $this->assertStringContainsString('came back', $ticket->activities()->latest('id')->first()->description);

        $html = $this->take($this->eml('new@client.test', '<html><style>p{color:red}</style><body><p>Habari</p><p>One<br>two &amp; three</p><script>alert(1)</script></body></html>', ['Content-Type' => 'text/html; charset=utf-8']));
        $this->assertSame("Habari\n\nOne\ntwo & three", $html->messages()->sole()->body);

        $mixed = "--b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nSee the files\r\n--b\r\nContent-Type: text/plain; name=\"log.txt\"\r\nContent-Disposition: attachment; filename=\"log.txt\"\r\n\r\nline one\r\n--b\r\nContent-Type: application/x-msdownload; name=\"virus.exe\"\r\nContent-Disposition: attachment; filename=\"virus.exe\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode("MZ\0\0binary")."\r\n--b--";
        $with = $this->take($this->eml('new@client.test', $mixed, ['Content-Type' => 'multipart/mixed; boundary="b"']))->messages()->sole();
        $this->assertSame(['log.txt'], $with->attachments()->pluck('name')->all());
        $this->assertStringContainsString('Left out: virus.exe', $with->body);
    }

    public function test_a_flood_from_one_address_is_kept_as_spam_without_an_answer(): void
    {
        foreach (range(1, 17) as $n) {
            $this->take($this->eml('loop@robot.test', "Number {$n}"));
        }

        $this->assertSame([15, 2], [Ticket::where('status', 'new')->count(), Ticket::where('status', 'spam')->count()]);
        Mail::assertSentCount(15);
        $this->get(Ticket::where('status', 'spam')->first()->publicUrl())->assertNotFound();
        $this->travel(31)->days();
        app(TicketService::class)->tick();
        $this->assertSame(0, Ticket::where('status', 'spam')->count());
    }

    public function test_others_only_see_what_they_were_given_and_clients_never_see_notes(): void
    {
        [$mine, $other] = [$this->ticket(), $this->ticket(['subject' => 'Secret'])];
        $this->actingAs($this->manager)->post($mine->url().'/assign', ['assignee_id' => $this->staff->id])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->staff, OfficeNotification::class, fn ($n) => $n->title === 'Ticket assigned to you');
        $this->post($mine->url().'/messages', ['body' => 'They have not paid. @Sam Said look.', 'internal' => true, 'files' => [UploadedFile::fake()->create('note.txt', 1)]])->assertSessionHasNoErrors();
        $this->assertNull($mine->fresh()->first_response_at);
        $file = TicketMessage::where('internal', true)->sole()->attachments()->sole();

        $this->actingAs($this->staff);
        $this->get('/office/support')->assertInertia(fn (AssertableInertia $p) => $p->has('tickets.data', 1)->where('tickets.data.0.id', $mine->id)->where('manage', false));
        $this->get($mine->url())->assertOk();
        $this->get("/office/attachments/{$file->id}")->assertOk();
        $this->get($other->url())->assertForbidden();
        $this->post($other->url().'/messages', ['body' => 'x'])->assertForbidden();
        $this->post($mine->url().'/assign', ['assignee_id' => null])->assertForbidden();
        $this->get('/office/support/report')->assertForbidden();
        $this->put('/office/support/settings/hours', [])->assertForbidden();
        // The client can only be changed by the support team.
        $this->put($mine->url(), ['priority' => 'high', 'email' => 'me@evil.test'])->assertSessionHasNoErrors();
        $this->assertSame(['high', 'asha@helix.test'], [$mine->fresh()->priority, $mine->fresh()->email]);
        $this->post($mine->url().'/messages', ['body' => 'We look into it.', 'next' => 'open'])->assertSessionHasNoErrors();

        auth('web')->logout();
        $page = $this->get("/ticket/{$mine->token}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn (AssertableInertia $p) => $p->component('site/ticket')->has('messages', 2)->missing('ticket.clock')->missing('ticket.priority')->missing('ticket.id'));
        $this->assertStringNotContainsString('not paid', $page->getContent());
        $this->get("/ticket/{$mine->token}/files/{$file->id}")->assertNotFound();
        $this->get('/ticket/wrong')->assertNotFound();
    }

    public function test_the_clock_stands_still_while_the_client_has_to_answer(): void
    {
        Holiday::create(['date' => '2027-03-04', 'name' => 'Holiday']);
        $ticket = $this->ticket(['priority' => 'urgent']); // 1 and 8 hours
        $this->assertSame(['2027-03-03 10:00', '2027-03-03 17:00'], [$ticket->respond_by->format('Y-m-d H:i'), $ticket->resolve_by->format('Y-m-d H:i')]);

        $this->travelTo('2027-03-03 09:50');
        app(TicketService::class)->tick();
        app(TicketService::class)->tick();
        $this->assertSame([1, 0], [$ticket->fresh()->respond_alert, $ticket->fresh()->resolve_alert]);
        Notification::assertSentToTimes($this->manager, OfficeNotification::class, 2); // it came in, and the warning
        $this->travelTo('2027-03-03 10:30');
        app(TicketService::class)->tick();
        app(TicketService::class)->tick();
        $this->assertSame(2, $ticket->fresh()->respond_alert);
        Notification::assertSentToTimes($this->manager, OfficeNotification::class, 3);

        $this->travelTo('2027-03-03 11:00');
        $service = app(TicketService::class);
        $service->reply($ticket, $this->manager, 'What do you see?', false, 'waiting');
        $this->assertFalse($ticket->answeredInTime());
        // Six hours of today, no holiday, and two hours of Friday go by until the answer. Six were left.
        $this->travelTo('2027-03-05 10:00');
        $service->answered($ticket, 'A white page');
        $this->assertSame([480, 'open', '2027-03-05 16:00'], [$ticket->paused_minutes, $ticket->status, $ticket->resolve_by->format('Y-m-d H:i')]);
        // Less urgent: 40 hours, and still without the time of waiting.
        $service->update($ticket, ['priority' => 'medium']);
        $this->assertSame('2027-03-11 12:00', $ticket->resolve_by->format('Y-m-d H:i'));

        $service->status($ticket, 'resolved');
        $this->assertTrue($ticket->solvedInTime());
        $this->travelTo('2027-03-12 09:00');
        $service->tick();
        $this->assertSame('resolved', $ticket->fresh()->status);
        $this->travelTo('2027-03-12 10:01');
        $service->tick();
        $this->assertSame('closed', $ticket->fresh()->status);
    }

    public function test_the_client_answers_opens_again_and_rates_once(): void
    {
        $ticket = $this->ticket();
        $url = "/ticket/{$ticket->token}";
        $this->post("{$url}/rating", ['rating' => 5])->assertSessionHasErrors('rating');
        $this->post("{$url}/solved")->assertSessionHasNoErrors();
        $this->post("{$url}/rating", ['rating' => 6])->assertSessionHasErrors('rating');
        $this->post("{$url}/rating", ['rating' => 2, 'note' => 'Slow'])->assertSessionHasNoErrors();
        $this->post("{$url}/rating", ['rating' => 5])->assertSessionHasErrors('rating');
        $this->assertSame(2, $ticket->fresh()->rating);
        $this->post("{$url}/messages", ['body' => 'Again broken', 'files' => [UploadedFile::fake()->image('a.png')]])->assertRedirect()->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame(['new', null, null], [$ticket->status, $ticket->resolved_at, $ticket->rating]);
        $file = $ticket->messages()->latest('id')->first()->attachments()->sole();
        $this->get("{$url}/files/{$file->id}")->assertOk();
        $this->get("/ticket/{$this->ticket(['email' => 'x@y.test'])->token}/files/{$file->id}")->assertNotFound();
    }

    public function test_two_tickets_of_one_client_become_one(): void
    {
        [$a, $b, $strange] = [$this->ticket(), $this->ticket(['subject' => 'Same thing']), $this->ticket(['email' => 'x@other.test', 'name' => 'X'])];
        $this->actingAs($this->manager);
        $this->post($a->url().'/merge', ['into_id' => $strange->id])->assertSessionHasErrors('number');
        $this->post($a->url().'/merge', ['into_id' => $a->id])->assertSessionHasErrors('number');
        $this->post($a->url().'/merge', ['into_id' => $b->id])->assertSessionHasNoErrors()->assertRedirect($b->url());
        $this->assertSame([0, 2, 'closed'], [$a->messages()->count(), $b->messages()->count(), $a->fresh()->status]);
        $this->get($a->url())->assertRedirect($b->url());
        $this->post($a->url().'/messages', ['body' => 'x'])->assertStatus(422);
        $this->get("/ticket/{$a->token}")->assertRedirect($b->publicUrl());
        $this->assertTrue($b->is($this->take($this->eml('asha@helix.test', 'More', ['In-Reply-To' => "<ticket.{$a->token}.0@allos.co.tz>"]))));
    }

    public function test_a_ticket_becomes_a_task_and_hears_when_it_is_done(): void
    {
        $project = $this->project($this->manager, [$this->staff]);
        $ticket = $this->ticket();
        $this->post($ticket->url().'/assign', ['assignee_id' => $this->staff->id]);
        $data = ['project_id' => $project->id, 'title' => 'Fix the login', 'kind' => 'bug', 'priority' => 'high'];
        $this->post($ticket->url().'/task', $data)->assertSessionHasNoErrors();
        $this->post($ticket->url().'/task', $data)->assertStatus(422);
        $task = Task::sole();
        $this->assertSame($task->id, $ticket->fresh()->task_id);
        $this->get($ticket->url())->assertOk();
        $this->put("/office/tasks/{$task->id}/status", ['status' => 'done'])->assertRedirect()->assertSessionHasNoErrors();
        Notification::assertSentTo($this->staff, OfficeNotification::class, fn ($n) => $n->title === 'The task of a ticket is finished');
    }

    public function test_time_counts_against_the_hours_of_the_contract(): void
    {
        $fast = SlaPolicy::create(['name' => 'Fast', 'times' => ['urgent' => [30, 60], 'high' => [30, 60], 'medium' => [30, 60], 'low' => [30, 60]]]);
        $contract = Contract::create(['number' => 'CON-1', 'token' => 'a', 'client_id' => $this->client->id, 'type' => 'retainer', 'title' => 'Care', 'currency' => 'TZS', 'starts_on' => '2027-01-15', 'ends_on' => '2027-12-31', 'status' => 'active', 'included_minutes' => 600, 'carry_over' => true, 'owner_id' => $this->manager->id, 'sla_policy_id' => $fast->id]);
        $ticket = $this->ticket();
        $this->assertSame([$contract->id, '09:30'], [$ticket->contract_id, $ticket->respond_by->format('H:i')]);
        $this->actingAs($this->manager);
        $log = fn (array $d) => $this->post($ticket->url().'/times', ['minutes' => 60, 'worked_on' => '2027-03-03', 'covered' => true, ...$d])->assertSessionHasNoErrors();
        $log(['worked_on' => '2027-01-20', 'minutes' => 540]);
        $log(['worked_on' => '2027-02-10', 'minutes' => 700]);
        $log(['minutes' => 100, 'covered' => false]);
        Notification::assertSentTo($this->manager, OfficeNotification::class, fn ($n) => $n->title === '80% of the support hours are used' && str_contains($n->body, 'January'));
        // One hour left in January, 40 minutes too many in February, a fresh start in March.
        $this->assertSame([[0, 0, 0], [60, 700, 40], [0, 540, 0]], array_map(fn ($m) => [$m['carried'], $m['used'], $m['extra']], SupportHours::months($contract)));
        $log(['minutes' => 600]);
        Notification::assertSentTo($this->manager, OfficeNotification::class, fn ($n) => $n->title === 'The support hours of a contract are used up' && str_contains($n->body, 'March'));
        $this->post($ticket->url().'/times', ['minutes' => 60, 'worked_on' => '2027-03-04'])->assertSessionHasErrors('worked_on');
        $this->get("/office/contracts/{$contract->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('hours', 3)->has('tickets', 1));

        $time = $ticket->times()->latest('id')->first();
        $this->post($ticket->url().'/assign', ['assignee_id' => $this->staff->id]);
        $this->actingAs($this->staff)->delete($ticket->url()."/times/{$time->id}")->assertForbidden();
        $this->actingAs($this->manager)->delete($ticket->url()."/times/{$time->id}")->assertSessionHasNoErrors();
        $this->delete("/office/clients/{$this->client->id}")->assertStatus(422);
    }

    public function test_pages_report_and_lists(): void
    {
        [$a, $b] = [$this->ticket(['priority' => 'high']), $this->ticket(['email' => 'who@nowhere.test', 'name' => 'Who'])];
        $service = app(TicketService::class);
        $service->reply($a, $this->manager, 'Done', false, 'resolved');
        $service->rate($a, 4, 'Good');
        $service->reply($b, $this->manager, 'Hello', false, 'open');
        $this->travel(9)->days();
        $this->actingAs($this->manager);

        foreach (Ticket::QUEUES as $queue) {
            $this->get("/office/support?queue={$queue}")->assertOk();
        }

        $this->get('/office/support?queue=overdue')->assertInertia(fn (AssertableInertia $p) => $p->has('tickets.data', 1)->where('tickets.data.0.id', $b->id)->where('tickets.data.0.clock.late', true));
        $this->get('/office/support?queue=all&search=nowhere')->assertInertia(fn (AssertableInertia $p) => $p->has('tickets.data', 1));
        $this->get('/office/support/report?month=2027-03')->assertInertia(fn (AssertableInertia $p) => $p->where('all.count', 2)->where('all.solved', 1)->where('all.answer_ok', 100)->where('all.solution_ok', 50)->where('all.stars', 4)->has('clients', 1)->has('people', 1)->has('comments', 1));
        $this->assertStringContainsString($a->number, $this->get('/office/support/report/export?month=2027-03')->assertOk()->streamedContent());
        $this->assertStringContainsString($a->number, $this->get('/office/support/export?queue=all')->assertOk()->streamedContent());
        $this->get("/office/clients/{$this->client->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('tickets', 1));
        $this->get($b->url())->assertInertia(fn (AssertableInertia $p) => $p->has('others', 0)->where('manage', true));
        $this->get('/office/support/settings')->assertOk();
        $this->get('/office')->assertOk();
        $this->post('/office/support', ['client_id' => $this->client->id, 'subject' => 'Call', 'body' => 'Asked for a report', 'channel' => 'phone', 'kind' => 'request', 'priority' => 'low'])->assertSessionHasNoErrors();
        $this->assertSame(['Helix', 'info@helix.test', $this->manager->id], [Ticket::latest('id')->first()->name, Ticket::latest('id')->first()->email, Ticket::latest('id')->first()->user_id]);
        $this->post('/office/support', ['subject' => 'Call', 'body' => 'x', 'channel' => 'phone', 'kind' => 'request', 'priority' => 'low'])->assertSessionHasErrors('name');
    }

    public function test_settings_of_support(): void
    {
        $this->actingAs($this->manager);
        $this->put('/office/support/settings/hours', ['support_from' => '09:00', 'support_until' => '16:00', 'support_days' => [6, 1], 'support_close_days' => 3])->assertSessionHasNoErrors();
        $this->assertSame(['09:00', '1,6'], [Setting::support()['support_from'], Setting::support()['support_days']]);
        $this->put('/office/support/settings/hours', ['support_from' => '09:00', 'support_until' => '08:00', 'support_days' => [], 'support_close_days' => 3])->assertSessionHasErrors(['support_until', 'support_days']);
        $times = collect(Ticket::PRIORITIES)->flatMap(fn ($p) => ["{$p}_answer" => 0.5, "{$p}_solution" => 4])->all();
        $this->post('/office/support/settings/policies', ['name' => 'Gold', ...$times])->assertSessionHasNoErrors();
        $this->assertSame([30, 240], SlaPolicy::firstWhere('name', 'Gold')->times['urgent']);
        $this->post('/office/support/settings/policies', ['name' => 'Bad', ...$times, 'low_solution' => 0.25])->assertSessionHasErrors('low_solution');
        $this->delete('/office/support/settings/policies/'.SlaPolicy::firstWhere('is_default', true)->id)->assertStatus(422);
        $this->post('/office/support/settings/replies', ['title' => 'Hi', 'body' => 'Dear :name'])->assertSessionHasNoErrors();

        // The mailbox belongs to administrators, and its password never comes back.
        $box = ['support_email' => 'support@allos.co.tz', 'imap_host' => 'mail.allos.co.tz', 'imap_port' => 993, 'imap_username' => 'support@allos.co.tz', 'imap_folder' => 'INBOX', 'mailbox_on' => true];
        $this->put('/office/support/settings/mailbox', $box)->assertForbidden();
        Setting::put(['mailbox_on' => '0']);
        $this->actingAs($this->person('Admin'))->put('/office/support/settings/mailbox', $box)->assertSessionHasErrors('imap_password');
        $this->put('/office/support/settings/mailbox', [...$box, 'imap_password' => 'open-sesame'])->assertSessionHasNoErrors();
        $this->assertSame(['open-sesame', '2027-03-03'], [Crypt::decryptString(Setting::find('imap_password')->value), Setting::support()['mailbox_since']]);
        $this->assertStringNotContainsString('open-sesame', $this->get('/office/support/settings')->assertOk()->getContent());
    }

    public function test_without_email_the_page_hands_over_the_link(): void
    {
        Setting::whereKey('mail_host')->delete();
        config(['mail.default' => 'log']);
        $ticket = $this->ticket();
        Mail::assertNothingSent();
        $this->actingAs($this->manager)->get($ticket->url())->assertInertia(fn (AssertableInertia $p) => $p->where('canMail', false)->where('ticket.link', $ticket->publicUrl()));
        $job = new SendTicketMail($ticket->id);
        $job->failed(null);
        $this->assertStringContainsString('could not be sent', $ticket->activities()->latest('id')->first()->description);
    }
}
