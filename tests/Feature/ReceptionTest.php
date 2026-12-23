<?php

namespace Tests\Feature;

use App\Models\Meeting;
use App\Models\Parcel;
use App\Models\PhoneMessage;
use App\Models\Room;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceptionTest extends TestCase
{
    use RefreshDatabase;

    private User $desk;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        $this->desk = $this->person('Receptionist');
        $this->host = $this->person();
    }

    public function test_an_announced_guest_is_let_in_answered_and_checked_out(): void
    {
        $this->travelTo(today()->setTime(9, 0));
        $this->actingAs($this->host)->post('/office/visitors', ['name' => 'Neema', 'phone' => '0712 345 678', 'expected_at' => today()->setTime(10, 0)->toDateTimeString(), 'host_id' => $this->desk->id])->assertSessionHasNoErrors();
        $visitor = Visitor::sole();
        $this->assertSame($this->host->id, $visitor->host_id); // people announce guests of their own
        $this->get('/office/reception')->assertForbidden();
        $this->post("/office/reception/visitors/{$visitor->id}/in")->assertForbidden();
        $this->post("/office/visitors/{$visitor->id}/answer", ['answer' => 'coming'])->assertForbidden();

        $this->actingAs($this->desk)->get('/office/reception')->assertInertia(fn ($p) => $p->has('expected', 1)->has('inside', 0)->where('badge', '1'));
        $this->post("/office/reception/visitors/{$visitor->id}/in", ['id_type' => 'national_id', 'id_number' => '1990-1', 'vehicle' => 'T 1 ABC', 'people' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['1', 2, $this->desk->id], [$visitor->refresh()->badge, $visitor->people, $visitor->checked_in_by]);
        $this->assertSame('Your visitor has arrived', $this->host->notifications()->sole()->data['title']);
        $this->post("/office/reception/visitors/{$visitor->id}/in")->assertStatus(422);

        Visitor::create(['name' => 'Some Day', 'host_id' => $this->host->id]);
        $this->get('/office/reception')->assertInertia(fn ($p) => $p->has('expected', 1)->where('expected.0.name', 'Some Day'));

        // A badge is worn by one guest at a time, and the free ones are found again.
        $this->post('/office/reception/visitors', ['name' => 'Walk In', 'badge' => '1'])->assertSessionHasErrors('badge');
        $this->post('/office/reception/visitors', ['name' => 'Walk In'])->assertSessionHasNoErrors();
        $this->assertSame('2', Visitor::firstWhere('name', 'Walk In')->badge);
        $this->get('/office/reception')->assertInertia(fn ($p) => $p->where('counts.people', 3)->has('inside', 2));
        $this->assertStringStartsWith('%PDF', $this->get("/office/reception/visitors/{$visitor->id}/badge")->getContent());
        $this->assertStringStartsWith('%PDF', $this->get('/office/reception/inside')->getContent());

        $this->actingAs($this->host)->get('/office/visitors')->assertInertia(fn ($p) => $p->has('here', 1)->missing('here.0.id_number'));
        $this->post("/office/visitors/{$visitor->id}/answer", ['answer' => 'wait', 'note' => '10 minutes'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('asks to wait', $this->desk->notifications()->sole()->data['title']);
        $this->delete("/office/visitors/{$visitor->id}")->assertForbidden();

        $this->travel(90)->minutes();
        $this->actingAs($this->desk)->post("/office/reception/visitors/{$visitor->id}/out")->assertSessionHasNoErrors();
        $this->post("/office/reception/visitors/{$visitor->id}/out")->assertStatus(422);
        $this->get('/office/reception/visits?search=T 1 ABC')->assertInertia(fn ($p) => $p->has('visits.data', 1)->where('totals.minutes', 90)->where('hosts.0.name', $this->host->name));
        $this->assertStringContainsString('1990-1', $this->get('/office/reception/visits/export')->streamedContent());
        // The same number in another notation finds the guest again.
        $this->getJson('/office/reception/lookup?phone=%2B255712345678')->assertJson(['name' => 'Neema', 'id_number' => '1990-1', 'visits' => 1]);
        $this->assertSame([], $this->getJson('/office/reception/lookup?phone=0712')->json());

        $this->travelTo(today()->addDay()->setTime(7, 0));
        $this->artisan('office:remind daily');
        $this->assertSame(1, $this->desk->notifications()->where('data', 'like', '%not checked out%')->count());
    }

    public function test_messages_reach_the_colleague(): void
    {
        $form = ['user_id' => $this->host->id, 'caller' => 'Mr Mushi', 'phone' => '0755', 'body' => 'Call about the contract', 'urgent' => true, 'call_back' => true];
        $this->actingAs($this->host)->post('/office/reception/messages', $form)->assertForbidden();
        $this->actingAs($this->desk)->post('/office/reception/messages', $form)->assertSessionHasNoErrors();
        $message = PhoneMessage::sole();
        $this->assertSame('Urgent message from the reception', $this->host->notifications()->sole()->data['title']);
        $this->post("/office/visitors/messages/{$message->id}/done")->assertForbidden();
        $this->put("/office/reception/messages/{$message->id}", [...$form, 'caller' => 'Mr Moshi'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->host->notifications()->count());
        $this->actingAs($this->host)->get('/office')->assertInertia(fn ($p) => $p->where('stats.Messages for me', 1));
        $this->post("/office/visitors/messages/{$message->id}/done")->assertSessionHasNoErrors();
        $this->actingAs($this->desk)->get('/office/reception/messages?open=1')->assertInertia(fn ($p) => $p->has('messages.data', 0));
        $this->delete("/office/reception/messages/{$message->id}")->assertSessionHasNoErrors();
    }

    public function test_parcels_are_logged_collected_and_sent(): void
    {
        $this->actingAs($this->desk)->post('/office/reception/parcels', ['direction' => 'in', 'kind' => 'parcel', 'outside' => 'DHL Nairobi', 'user_id' => $this->host->id, 'place' => 'Shelf 2'])->assertSessionHasNoErrors();
        $parcel = Parcel::sole();
        $this->assertSame('Something came for you', $this->host->notifications()->sole()->data['title']);
        $this->travel(3)->days();
        $this->artisan('office:remind daily');
        $this->assertSame(2, $this->host->notifications()->count());
        $this->post("/office/reception/parcels/{$parcel->id}/done", ['name' => ''])->assertSessionHasNoErrors();
        $this->assertSame($this->host->name, $parcel->refresh()->done_name);
        $this->post("/office/reception/parcels/{$parcel->id}/done")->assertStatus(422);
        $this->post('/office/reception/parcels', ['direction' => 'out', 'kind' => 'letter', 'outside' => 'TRA', 'user_id' => $this->host->id, 'courier' => 'EMS', 'tracking' => 'EE1'])->assertSessionHasNoErrors();
        $this->get('/office/reception/parcels?direction=out&open=1&search=EE1')->assertInertia(fn ($p) => $p->has('parcels.data', 1));
        $this->post('/office/reception/parcels/'.Parcel::latest('id')->value('id').'/done', ['name' => 'EMS rider'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->host->notifications()->where('data', 'like', '%on its way%')->count());
        $this->actingAs($this->host)->get('/office/visitors?view=parcels')->assertInertia(fn ($p) => $p->has('parcels', 2));
    }

    public function test_the_desk_sees_rooms_and_who_is_in_without_private_titles(): void
    {
        $this->travelTo(today()->setTime(10, 0));
        $room = Room::create(['name' => 'Board room']);
        $meeting = Meeting::create(['title' => 'Secret plan', 'organizer_id' => $this->host->id, 'room_id' => $room->id, 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHour()]);
        $meeting->attendees()->attach($this->host);
        $this->actingAs($this->host)->post('/office/attendance/in', ['place' => 'office']);
        $page = $this->actingAs($this->desk)->get('/office/reception');
        $page->assertInertia(fn ($p) => $p->has('meetings', 1)->missing('meetings.0.title')->whereNot('rooms.0.busy_until', null));
        $this->assertStringNotContainsString('Secret plan', $page->getContent());
        $this->get('/office/reception/people')->assertInertia(fn ($p) => $p->where('people', fn ($list) => collect($list)->firstWhere('id', $this->host->id)['meeting']['room'] === 'Board room'));
    }
}
