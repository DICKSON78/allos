<?php

namespace Tests\Feature;

use App\Mail\GuestMail;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MeetingTest extends TestCase
{
    use RefreshDatabase;

    private User $boss;

    private User $ann;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-02 07:00:00'); // a Monday
        $this->boss = $this->person();
        $this->ann = $this->person();
    }

    private function form(array $more = []): array
    {
        return ['title' => 'Plan', 'starts_at' => '2026-03-03T10:00', 'ends_at' => '2026-03-03T11:00', 'attendee_ids' => [$this->ann->id], ...$more];
    }

    private function plan(array $more = []): Meeting
    {
        $this->actingAs($this->boss)->post('/office/meetings', $this->form($more))->assertSessionHasNoErrors();

        return Meeting::orderBy('id')->first();
    }

    private function answer(Meeting $meeting, User $user): ?string
    {
        return $meeting->attendees()->findOrFail($user->id)->pivot->answer;
    }

    public function test_people_answer_and_a_new_time_asks_again(): void
    {
        $meeting = $this->plan();
        $this->assertSame(['yes', null], [$this->answer($meeting, $this->boss), $this->answer($meeting, $this->ann)]);
        $this->actingAs($this->ann)->get('/office/meetings')->assertInertia(fn ($p) => $p->has('waiting', 1)->has('meetings', 1)->has('list.data', 1));
        $this->post("/office/meetings/{$meeting->id}/answer", ['answer' => 'no', 'note' => 'At a client'])->assertSessionHasNoErrors();
        $this->assertSame('At a client', $meeting->attendees()->find($this->ann->id)->pivot->note);
        $this->assertStringContainsString('cannot come', $this->boss->notifications()->sole()->data['title']);
        $this->get('/office/meetings')->assertInertia(fn ($p) => $p->has('waiting', 0));
        $this->actingAs($this->person())->post("/office/meetings/{$meeting->id}/answer", ['answer' => 'yes'])->assertNotFound();
        $this->actingAs($this->ann)->put("/office/meetings/{$meeting->id}", $this->form())->assertForbidden();

        // Those who said no are not reminded.
        $this->ann->notifications()->delete();
        $this->travelTo('2026-03-03 09:50:00');
        $this->artisan('office:remind', ['what' => 'meetings'])->assertSuccessful();
        $this->assertSame(0, $this->ann->notifications()->count());

        $this->actingAs($this->boss)->put("/office/meetings/{$meeting->id}", $this->form(['title' => 'Other']))->assertSessionHasNoErrors();
        $this->assertSame('no', $this->answer($meeting, $this->ann));
        $this->put("/office/meetings/{$meeting->id}", $this->form(['starts_at' => '2026-03-04T10:00', 'ends_at' => '2026-03-04T11:00']))->assertSessionHasNoErrors();
        $this->assertSame(['yes', null], [$this->answer($meeting, $this->boss), $this->answer($meeting, $this->ann)]);

        $this->travelTo('2026-03-05 09:00:00');
        $this->actingAs($this->ann)->post("/office/meetings/{$meeting->id}/answer", ['answer' => 'yes'])->assertStatus(422);
    }

    public function test_a_series_is_booked_moved_and_cancelled_together(): void
    {
        $room = Room::create(['name' => 'Big']);
        Meeting::create(['title' => 'Other', 'organizer_id' => $this->ann->id, 'room_id' => $room->id, 'starts_at' => '2026-03-17 10:30', 'ends_at' => '2026-03-17 11:30']);
        $weekly = ['room_id' => $room->id, 'repeat' => 'weekly', 'repeat_until' => '2026-03-31'];
        $this->actingAs($this->boss)->post('/office/meetings', $this->form($weekly))->assertSessionHasErrors(['room_id' => 'The room is already booked on 17 Mar 2026 at this time.']);
        $this->assertSame(1, Meeting::count());
        Meeting::query()->delete();

        $this->post('/office/meetings', $this->form($weekly))->assertSessionHasNoErrors();
        $days = fn () => Meeting::orderBy('starts_at')->get()->map(fn ($m) => $m->starts_at->format('md H'))->all();
        $this->assertSame(['0303 10', '0310 10', '0317 10', '0324 10', '0331 10'], $days());
        $this->assertStringEndsWith('and 4 later ones', $this->ann->notifications()->sole()->data['body']);

        // Asked about once, answered once, except for what was answered before.
        $ids = Meeting::orderBy('starts_at')->pluck('id');
        $this->actingAs($this->ann)->post("/office/meetings/{$ids[2]}/answer", ['answer' => 'no'])->assertSessionHasNoErrors();
        $this->get('/office/meetings')->assertInertia(fn ($p) => $p->has('waiting', 1)->where('waiting.0.more', 3));
        $this->post("/office/meetings/{$ids[0]}/answer", ['answer' => 'yes', 'following' => true])->assertSessionHasNoErrors();
        $this->assertSame(['yes', 'yes', 'no', 'yes', 'yes'], Meeting::orderBy('starts_at')->get()->map(fn ($m) => $this->answer($m, $this->ann))->all());
        $this->actingAs($this->boss);

        // From the second one on it takes place a week later: each lands on a time that belonged to the series.
        $second = Meeting::orderBy('starts_at')->skip(1)->first();
        $this->get("/office/meetings/{$second->id}")->assertInertia(fn ($p) => $p->where('later', 3));
        $this->put("/office/meetings/{$second->id}", $this->form(['room_id' => $room->id, 'starts_at' => '2026-03-17T10:00', 'ends_at' => '2026-03-17T11:00', 'following' => true]))->assertSessionHasNoErrors();
        $this->assertSame(['0303 10', '0317 10', '0324 10', '0331 10', '0407 10'], $days());
        $this->put("/office/meetings/{$second->id}", $this->form(['starts_at' => '2026-03-17T14:00', 'ends_at' => '2026-03-17T15:00']))->assertSessionHasNoErrors();
        $this->assertSame(['0303 10', '0317 14', '0324 10', '0331 10', '0407 10'], $days());

        $this->delete("/office/meetings/{$second->id}", ['following' => true])->assertSessionHasNoErrors();
        $this->assertSame(['0303 10'], $days());

        $this->post('/office/meetings', $this->form(['starts_at' => '2026-03-06T08:00', 'ends_at' => '2026-03-06T08:15', 'repeat' => 'daily', 'repeat_until' => '2026-03-10']))->assertSessionHasNoErrors();
        $this->assertSame(['0303 10', '0306 08', '0309 08', '0310 08'], $days()); // no weekend
        $this->post('/office/meetings', $this->form(['repeat' => 'daily', 'repeat_until' => '2026-12-31']))->assertSessionHasErrors('repeat_until');
        $this->post('/office/meetings', $this->form(['repeat' => 'weekly', 'repeat_until' => '2026-03-05']))->assertSessionHasErrors('repeat_until');
    }

    public function test_the_check_finds_busy_people_free_rooms_and_other_times(): void
    {
        $room = Room::create(['name' => 'Big']);
        $free = Room::create(['name' => 'Small']);
        $meeting = $this->plan(['room_id' => $room->id]);
        $away = $this->person();
        LeaveRequest::create(['user_id' => $away->id, 'leave_type_id' => LeaveType::firstOrFail()->id, 'starts_on' => '2026-03-03', 'ends_on' => '2026-03-03', 'days' => 1, 'status' => 'approved']);
        $ask = fn (array $more = []) => $this->getJson('/office/meetings/check?'.http_build_query(['starts_at' => '2026-03-03T10:30', 'ends_at' => '2026-03-03T11:30', 'people' => [$this->ann->id], 'room_id' => $room->id, ...$more]))->assertOk();

        $this->actingAs($this->person());
        $result = $ask()->assertJsonPath('busy.0.why', 'meeting')->assertJsonPath('rooms', [$free->id])->assertJsonCount(4, 'slots')->json();
        $this->assertStringStartsWith('2026-03-03T08:00', $result['slots'][0]['starts_at']);
        $this->assertStringStartsWith('2026-03-03T09:00', $result['slots'][1]['starts_at']);
        $this->assertStringStartsWith('2026-03-03T11:00', $result['slots'][2]['starts_at']);
        $result = $ask(['people' => [$away->id]])->assertJsonPath('busy.0.why', 'away')->json();
        $this->assertStringStartsWith('2026-03-04T08:00', $result['slots'][0]['starts_at']);
        $ask(['except' => $meeting->id])->assertJsonPath('busy', [])->assertJsonCount(2, 'rooms');

        // The board of rooms says who, and keeps what it is about to the people in it.
        $this->get('/office/meetings/rooms?date=2026-03-03')->assertInertia(fn ($p) => $p->has('bookings', 1)->where('bookings.0.title', null)->where('bookings.0.organizer', $this->boss->name));
        $this->actingAs($this->ann)->get('/office/meetings/rooms?date=2026-03-03')->assertInertia(fn ($p) => $p->where('bookings.0.title', 'Plan'));
        $this->post('/office/rooms', ['name' => 'Mine'])->assertForbidden();
    }

    public function test_guests_are_expected_at_reception_and_get_mail(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->assertTrue(Setting::canSendMail());
        $meeting = $this->plan();
        $this->actingAs($this->ann)->post("/office/meetings/{$meeting->id}/guests", ['name' => 'G'])->assertForbidden();
        $this->actingAs($this->boss)->post("/office/meetings/{$meeting->id}/guests", ['name' => 'Guest', 'email' => 'guest@example.test'])->assertSessionHasNoErrors();
        $guest = Visitor::sole();
        $this->assertSame([$this->boss->id, '2026-03-03 10:00'], [$guest->host_id, $guest->expected_at->format('Y-m-d H:i')]);
        Mail::assertQueued(GuestMail::class, fn ($m) => $m->hasTo('guest@example.test') && str_contains($m->ics, 'SUMMARY:Plan') && str_contains($m->render(), 'Plan'));

        $this->put("/office/meetings/{$meeting->id}", $this->form(['starts_at' => '2026-03-04T10:00', 'ends_at' => '2026-03-04T11:00']))->assertSessionHasNoErrors();
        $this->assertSame('2026-03-04', $guest->refresh()->expected_at->toDateString());
        Mail::assertQueued(GuestMail::class, fn ($m) => str_starts_with($m->title, 'New time'));

        $here = $meeting->guests()->create(['name' => 'Here', 'host_id' => $this->boss->id, 'checked_in_at' => now()]);
        $this->delete("/office/meetings/{$meeting->id}/guests/{$here->id}")->assertStatus(422);
        $this->delete("/office/meetings/{$meeting->id}")->assertSessionHasNoErrors();
        Mail::assertQueued(GuestMail::class, fn ($m) => str_starts_with($m->title, 'Cancelled'));
        $this->assertSame([$here->id], Visitor::pluck('id')->all());
    }

    public function test_minutes_attendance_action_points_and_files(): void
    {
        Storage::fake('local');
        $meeting = $this->plan();
        $url = "/office/meetings/{$meeting->id}";
        $this->post("{$url}/attendance", ['user_id' => $this->ann->id, 'attended' => true])->assertStatus(422);
        $this->travelTo('2026-03-03 11:30:00');
        $this->post("{$url}/attendance", ['user_id' => $this->ann->id, 'attended' => true])->assertSessionHasNoErrors();
        $this->assertEquals(1, $meeting->attendees()->find($this->ann->id)->pivot->attended);

        $this->ann->notifications()->delete();
        $this->post("{$url}/minutes/send")->assertStatus(422);
        $this->put("{$url}/minutes", ['minutes' => 'We go on.'])->assertSessionHasNoErrors();
        $this->post("{$url}/minutes/send")->assertSessionHasNoErrors();
        $this->assertSame(['Minutes: Plan', 'We go on.'], [$this->ann->notifications()->sole()->data['title'], $this->ann->notifications()->sole()->data['body']]);
        $this->get('/office/meetings?search=go+on')->assertInertia(fn ($p) => $p->has('list.data', 1));

        // An action point stands alone, or is a task that says itself when it is done.
        $this->post("{$url}/actions", ['title' => 'Call them', 'user_id' => $this->ann->id, 'due_on' => '2026-03-04'])->assertSessionHasNoErrors();
        $project = $this->project($this->person('Manager'), [$this->boss]);
        $this->actingAs($this->boss);
        $this->post("{$url}/actions", ['title' => 'Build', 'user_id' => $this->ann->id, 'project_id' => $project->id])->assertSessionHasErrors('user_id');
        $project->members()->attach($this->ann);
        $this->post("{$url}/actions", ['title' => 'Build', 'user_id' => $this->ann->id, 'project_id' => $project->id])->assertSessionHasNoErrors();
        [$alone, $asTask] = MeetingAction::orderBy('id')->get()->all();
        $this->assertSame($asTask->task_id, Task::sole()->id);

        $this->travelTo('2026-03-04 08:00:00');
        $this->ann->notifications()->delete();
        $this->artisan('office:remind', ['what' => 'daily'])->assertSuccessful();
        $this->assertTrue($this->ann->notifications()->get()->contains(fn ($n) => $n->data['title'] === 'Action points from meetings'));

        $this->actingAs($this->person())->post("/office/meetings/actions/{$alone->id}/toggle")->assertForbidden();
        $this->actingAs($this->ann)->get('/office/meetings')->assertInertia(fn ($p) => $p->has('actions', 2));
        $this->post("/office/meetings/actions/{$alone->id}/toggle")->assertSessionHasNoErrors();
        $this->post("/office/meetings/actions/{$asTask->id}/toggle")->assertStatus(422);
        Task::sole()->update(['status' => 'done']);
        $this->get('/office/meetings')->assertInertia(fn ($p) => $p->has('actions', 0));
        $this->delete("/office/meetings/actions/{$alone->id}")->assertForbidden();

        $this->post("{$url}/files", ['file' => UploadedFile::fake()->create('slides.pdf', 5)])->assertSessionHasNoErrors();
        $file = $meeting->attachments()->sole();
        $this->get("/office/attachments/{$file->id}")->assertOk();
        $ics = $this->get("{$url}/calendar-file")->assertOk()->getContent();
        $this->assertStringContainsString("BEGIN:VEVENT\r\n", $ics);
        $this->actingAs($this->person())->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->get("{$url}/calendar-file")->assertNotFound();
        $this->post("{$url}/files", ['file' => UploadedFile::fake()->create('x.pdf', 5)])->assertNotFound();

        $this->actingAs($this->boss)->delete($url)->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($file->path);
        $this->assertSame(1, Task::count());
    }
}
