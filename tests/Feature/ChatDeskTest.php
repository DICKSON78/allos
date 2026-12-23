<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Call;
use App\Models\Channel;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Message;
use App\Models\PushSubscription;
use App\Models\ScheduledMessage;
use App\Models\Task;
use App\Models\User;
use App\Models\Webhook;
use App\Notifications\OfficeNotification;
use App\Notifications\PushChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Minishlink\WebPush\VAPID;
use Tests\TestCase;

class ChatDeskTest extends TestCase
{
    use RefreshDatabase;

    private function channel(User $owner, array $members = [], string $type = 'public', string $name = 'room'): Channel
    {
        $this->actingAs($owner)->post('/office/chat/channels', ['name' => $name, 'type' => $type, 'member_ids' => array_map(fn ($u) => $u->id, $members)])->assertSessionHasNoErrors();

        return Channel::firstWhere('name', $name);
    }

    private function say(User $who, Channel $channel, string $body, ?int $parent = null): int
    {
        return $this->actingAs($who)->postJson("/office/chat/{$channel->id}/messages", ['body' => $body, 'parent_id' => $parent])->assertCreated()->json('id');
    }

    public function test_channel_is_renamed_archived_restored_and_deleted(): void
    {
        Storage::fake('local');
        [$owner, $member] = [$this->person(), $this->person()];
        $channel = $this->channel($owner, [$member]);
        $url = "/office/chat/{$channel->id}";
        $this->channel($owner, [], 'public', 'taken');
        $this->put($url, ['name' => 'taken'])->assertSessionHasErrors('name');
        $this->put($url, ['name' => 'new-name', 'topic' => 'Plans'])->assertSessionHasNoErrors();
        $this->assertSame(['new-name', 'Plans'], [$channel->refresh()->name, $channel->topic]);
        $this->assertStringContainsString('#new-name', $channel->messages()->latest('id')->value('body'));
        $this->actingAs($member)->put($url, ['name' => 'mine'])->assertForbidden();
        $this->delete($url)->assertForbidden();

        $this->actingAs($owner)->post("{$url}/messages", ['files' => [UploadedFile::fake()->create('a.pdf', 5)]])->assertCreated();
        $path = Attachment::firstOrFail()->path;
        $this->deleteJson($url)->assertStatus(422);
        $this->post("{$url}/archive");
        $this->get('/office/chat/browse')->assertInertia(fn ($p) => $p->where('all', fn ($all) => collect($all)->firstWhere('id', $channel->id)['archived_at'] !== null)
            ->where('channels', fn ($c) => ! collect($c)->contains('id', $channel->id)));
        $this->post("{$url}/archive");
        $this->assertNull($channel->refresh()->archived_at);
        $this->post("{$url}/archive");
        $this->delete($url)->assertRedirect('/office/chat/browse');
        $this->assertModelMissing($channel);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_each_person_decides_what_a_channel_tells_them(): void
    {
        [$owner, $all, $usual, $nothing, $muted] = array_map(fn ($n) => $this->person(attributes: ['name' => $n]), ['Olu', 'All One', 'Usual Two', 'Nothing Three', 'Muted Four']);
        $channel = $this->channel($owner, [$all, $usual, $nothing, $muted]);
        $set = fn ($who, $notify, $mute = false) => $this->actingAs($who)->put("/office/chat/{$channel->id}/settings", ['notify' => $notify, 'muted' => $mute])->assertSessionHasNoErrors();
        $set($all, 'all');
        $set($nothing, 'nothing');
        $set($muted, 'all', true);

        Notification::fake();
        $this->say($owner, $channel, 'Hello');
        Notification::assertSentTo($all, OfficeNotification::class);
        Notification::assertNotSentTo([$usual, $nothing, $muted], OfficeNotification::class);

        Notification::fake();
        $this->say($owner, $channel, '@channel please read');
        Notification::assertSentTo([$all, $usual, $muted], OfficeNotification::class);
        Notification::assertNotSentTo($nothing, OfficeNotification::class);
    }

    public function test_groups_and_here_mention_the_right_people(): void
    {
        [$manager, $dev, $other, $outside] = [$this->person('Manager'), $this->person(), $this->person(), $this->person()];
        $channel = $this->channel($manager, [$dev, $other]);
        $this->actingAs($other)->post('/office/chat/groups', ['handle' => 'developers', 'name' => 'Developers', 'member_ids' => [$dev->id]])->assertForbidden();
        $this->actingAs($manager)->post('/office/chat/groups', ['handle' => 'here', 'name' => 'X', 'member_ids' => [$dev->id]])->assertSessionHasErrors('handle');
        $this->post('/office/chat/groups', ['handle' => 'developers', 'name' => 'Developers', 'member_ids' => [$dev->id, $outside->id]])->assertSessionHasNoErrors();

        Notification::fake();
        $id = $this->say($manager, $channel, 'Look @developers');
        Notification::assertSentTo($dev, OfficeNotification::class);
        Notification::assertNotSentTo([$other, $outside], OfficeNotification::class);
        $this->say($manager, $channel, 'Not a group: @developers-old');
        Notification::assertSentToTimes($dev, OfficeNotification::class, 1);
        $this->actingAs($dev)->get('/office/chat/mentions')->assertInertia(fn ($p) => $p->has('items', 1)->where('items.0.id', $id));

        Notification::fake();
        Cache::forget("seen:{$dev->id}");
        Cache::put("seen:{$other->id}", true, 60);
        $this->say($manager, $channel, '@here lunch');
        Notification::assertSentTo($other, OfficeNotification::class);
        Notification::assertNotSentTo($dev, OfficeNotification::class);
    }

    public function test_threads_page_counts_replies_until_they_are_read(): void
    {
        [$owner, $member, $third] = [$this->person(), $this->person(), $this->person()];
        $channel = $this->channel($owner, [$member, $third]);
        $root = $this->say($owner, $channel, 'Question');
        $this->actingAs($member)->postJson("/office/chat/{$channel->id}/read")->assertOk();
        $this->say($member, $channel, 'Answer', $root);
        $this->say($third, $channel, 'Another', $root);

        $this->actingAs($owner)->get('/office/chat/threads')->assertInertia(fn ($p) => $p->has('threads', 1)->where('threads.0.unread', 2)->where('threads.0.last.body', 'Another')->where('threads_unread', 1));
        // Replies stay out of the count of the channel itself.
        $this->actingAs($member)->get('/office/chat/threads')->assertInertia(fn ($p) => $p->where('threads.0.unread', 1)->where('channels', fn ($c) => collect($c)->firstWhere('id', $channel->id)['unread'] === 0));
        $this->postJson("/office/chat/messages/{$root}/read")->assertOk();
        $this->get('/office/chat/threads')->assertInertia(fn ($p) => $p->where('threads_unread', 0));
        $this->actingAs($this->person())->get('/office/chat/threads')->assertInertia(fn ($p) => $p->has('threads', 0));
    }

    public function test_unread_messages_and_opening_an_old_one(): void
    {
        [$owner, $member] = [$this->person(), $this->person()];
        $channel = $this->channel($owner, [$member]);
        $ids = [];

        for ($i = 0; $i < 45; $i++) {
            $ids[] = Message::create(['channel_id' => $channel->id, 'user_id' => $owner->id, 'body' => "no {$i}"])->id;
        }

        $this->actingAs($member)->postJson("/office/chat/{$channel->id}/read");
        $this->postJson("/office/chat/messages/{$ids[43]}/unread")->assertOk();
        $this->get("/office/chat/{$channel->id}")->assertInertia(fn ($p) => $p->where('channels', fn ($c) => collect($c)->firstWhere('id', $channel->id)['unread'] === 2)
            ->has('open.messages', 40)->where('open.older', true)->where('open.newer', false)->where('open.channel.last_read_id', $ids[42]));
        $this->get("/office/chat/{$channel->id}?message={$ids[20]}")->assertInertia(fn ($p) => $p->where('open.focus.id', $ids[20])->where('open.messages.0.id', $ids[6])->where('open.older', true)->where('open.newer', false));
        $this->getJson("/office/chat/{$channel->id}/messages?after={$ids[42]}")->assertJsonCount(2)->assertJsonPath('0.id', $ids[43]);
        $reply = $this->say($member, $channel, 'reply', $ids[1]);
        $this->get("/office/chat/{$channel->id}?message={$reply}")->assertInertia(fn ($p) => $p->where('open.focus.root_id', $ids[1])->where('open.focus.thread', true)->where('open.older', false));
    }

    public function test_saved_messages_remind_once(): void
    {
        [$owner, $member] = [$this->person(), $this->person()];
        $channel = $this->channel($owner, [$member], 'private');
        $id = $this->say($owner, $channel, 'Important');
        $this->actingAs($this->person())->postJson("/office/chat/messages/{$id}/save")->assertForbidden();
        $this->actingAs($member)->postJson("/office/chat/messages/{$id}/save", ['remind_at' => now()->subHour()->toIso8601String()])->assertStatus(422);
        // The browser sends its time in UTC.
        $this->postJson("/office/chat/messages/{$id}/save", ['remind_at' => now()->addMinutes(10)->utc()->toIso8601ZuluString()])->assertOk()->assertJsonPath('saved', true);
        $this->get('/office/chat/saved')->assertInertia(fn ($p) => $p->has('items', 1));

        Notification::fake();
        $this->artisan('office:chat');
        Notification::assertNothingSent();
        $this->travel(11)->minutes();
        $this->artisan('office:chat');
        $this->artisan('office:chat');
        Notification::assertSentToTimes($member, OfficeNotification::class, 1);

        $this->post("/office/chat/messages/{$id}/done");
        $this->get('/office/chat/saved')->assertInertia(fn ($p) => $p->has('items', 0));
        $this->get('/office/chat/saved?done=1')->assertInertia(fn ($p) => $p->has('items', 1));
        $channel->members()->detach($member);
        $this->get('/office/chat/saved?done=1')->assertInertia(fn ($p) => $p->has('items', 0));
        $this->deleteJson("/office/chat/messages/{$id}/save")->assertOk();
    }

    public function test_messages_are_sent_later_with_their_files(): void
    {
        Storage::fake('local');
        [$owner, $member] = [$this->person(), $this->person()];
        $channel = $this->channel($owner, [$member]);
        $url = "/office/chat/{$channel->id}";
        $this->postJson("{$url}/draft", ['body' => 'half'])->assertOk();
        $this->get('/office/chat/drafts')->assertInertia(fn ($p) => $p->where('drafts.0.body', 'half'));
        $this->get($url)->assertInertia(fn ($p) => $p->where('open.drafts.0', 'half'));
        $this->post("{$url}/schedule", ['body' => 'Morning', 'send_at' => now()->addHour()->toIso8601String(), 'files' => [UploadedFile::fake()->create('plan.pdf', 5)]])->assertCreated();
        $this->assertDatabaseCount('drafts', 0);
        $later = ScheduledMessage::firstOrFail();
        $file = $later->attachments()->firstOrFail();
        $this->get("/office/attachments/{$file->id}")->assertOk();
        $this->actingAs($member)->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->put("/office/chat/scheduled/{$later->id}", ['body' => 'x', 'send_at' => now()->addDay()])->assertForbidden();
        $this->artisan('office:chat');
        $this->assertDatabaseCount('messages', 0);
        $this->travel(61)->minutes();
        $this->artisan('office:chat');
        $this->artisan('office:chat');
        $message = Message::sole();
        $this->assertSame(['Morning', $owner->id], [$message->body, $message->user_id]);
        $this->actingAs($member)->get("/office/attachments/{$file->id}")->assertOk();

        // Somebody who left the channel cannot write in it any more.
        $this->actingAs($member)->postJson("{$url}/schedule", ['body' => 'Late', 'send_at' => now()->addMinute()->toIso8601String()])->assertCreated();
        $channel->members()->detach($member);
        $this->travel(2)->minutes();
        $this->artisan('office:chat');
        $this->assertDatabaseCount('messages', 1);
        $this->assertNotNull(ScheduledMessage::sole()->problem);
    }

    public function test_status_leave_and_do_not_disturb(): void
    {
        [$me, $away] = [$this->person(), $this->person()];
        $this->actingAs($me)->put('/office/chat/status', ['status_emoji' => 'not emoji'])->assertSessionHasErrors('status_emoji');
        $this->put('/office/chat/status', ['status_emoji' => '🏠', 'status_text' => 'At home', 'status_until' => now()->addHour()->toIso8601String()])->assertSessionHasNoErrors();
        LeaveRequest::create(['user_id' => $away->id, 'leave_type_id' => LeaveType::first()->id, 'starts_on' => today(), 'ends_on' => today(), 'days' => 1, 'status' => 'approved']);
        $status = fn ($who, $key) => fn ($s) => (collect($s)[$who->id][$key] ?? null);
        $this->get('/office/chat?list=1')->assertInertia(fn ($p) => $p->where('shared.statuses', fn ($s) => $status($me, 'text')($s) === 'At home' && $status($away, 'text')($s) === 'On leave'));
        $this->travel(61)->minutes();
        $this->get('/office/chat?list=1')->assertInertia(fn ($p) => $p->where('shared.statuses', fn ($s) => $status($me, 'text')($s) === null));

        $this->put('/office/chat/quiet', ['minutes' => 30]);
        $this->assertTrue($me->refresh()->isQuiet());
        $note = new OfficeNotification('a', 'b', '/office');
        $this->assertTrue($note->toBroadcast($me)->data['quiet']);
        $this->put('/office/chat/quiet', ['minutes' => 0]);
        $this->assertFalse($me->refresh()->isQuiet());
        $this->put('/office/chat/quiet', ['quiet_from' => '20:00', 'quiet_to' => '07:00'])->assertSessionHasNoErrors();
        $this->travelTo(today()->setTime(23, 0));
        $this->assertTrue($me->refresh()->isQuiet());
        $this->travelTo(today()->setTime(12, 0));
        $this->assertFalse($me->isQuiet());
    }

    public function test_task_command_and_cards_only_for_people_in_the_project(): void
    {
        [$lead, $ana, $out] = [$this->person('Manager'), $this->person(attributes: ['name' => 'Ana One']), $this->person()];
        $project = $this->project($lead, [$ana]);
        $chat = $project->channel;
        $message = $this->actingAs($lead)->postJson("/office/chat/{$chat->id}/task", ['title' => 'Write the report @ana one', 'due_on' => today()->toDateString()])->assertCreated();
        $task = Task::sole();
        $this->assertSame(['Write the report', $ana->id, $message->json('id')], [$task->title, $task->assignee_id, $task->message_id]);
        $message->assertJsonPath('tasks.0.code', 'POR-1')->assertJsonPath('tasks.0.assignee.name', 'Ana One');

        $open = $this->channel($lead, [$ana, $out]);
        $id = $this->say($lead, $open, 'See '.url($task->url()));
        $this->actingAs($out)->getJson("/office/chat/messages/{$id}")->assertJsonCount(0, 'tasks');
        $this->actingAs($ana)->getJson("/office/chat/messages/{$id}")->assertJsonCount(1, 'tasks');
        $this->postJson("/office/chat/{$open->id}/task", ['title' => 'No project'])->assertStatus(422);
        $this->actingAs($out)->postJson("/office/chat/{$open->id}/task", ['title' => 'Sneaky', 'project_id' => $project->id])->assertForbidden();
        $this->getJson("/office/chat/{$chat->id}/open")->assertForbidden();
        $this->actingAs($ana)->getJson("/office/chat/{$chat->id}/open")->assertOk()->assertJsonPath('channel.id', $chat->id);
    }

    public function test_other_apps_post_with_a_secret_address(): void
    {
        [$owner, $member] = [$this->person(), $this->person()];
        $channel = $this->channel($owner, [$member]);
        $this->actingAs($member)->post('/office/chat/apps', ['name' => 'Build', 'channel_id' => $channel->id])->assertForbidden();
        $this->actingAs($owner)->post('/office/chat/apps', ['name' => 'Build', 'channel_id' => $channel->id])->assertSessionHasNoErrors();
        $url = '/hooks/'.Webhook::sole()->token;
        $this->actingAs($member)->get('/office/chat/apps')->assertInertia(fn ($p) => $p->has('all', 0));
        auth()->logout();

        Notification::fake();
        $this->postJson($url, ['text' => 'Build <https://ci.example/7|number 7> failed @channel'])->assertOk();
        Notification::assertNothingSent();
        $message = Message::sole();
        $this->assertSame(['Build', 'Build [number 7](https://ci.example/7) failed channel'], [$message->bot_name, $message->body]);
        $this->postJson($url, [])->assertStatus(422);
        $this->postJson('/hooks/wrong', ['text' => 'x'])->assertNotFound();
        $this->postJson($url, ['ref' => 'refs/heads/main', 'sender' => ['login' => 'dev'], 'repository' => ['full_name' => 'a/b'], 'commits' => [['id' => 'abcdef123', 'url' => 'https://github.com/a/b/commit/abcdef123', 'message' => "Fix\nmore"]]], ['X-GitHub-Event' => 'push'])->assertOk();
        $this->assertStringContainsString('[abcdef1](https://github.com/a/b/commit/abcdef123) Fix', Message::latest('id')->value('body'));
        $this->postJson($url, ['action' => ['odd']], ['X-GitHub-Event' => 'issues'])->assertOk();
        $this->assertSame(2, Message::count());

        $this->actingAs($owner)->patchJson("/office/chat/messages/{$message->id}", ['body' => 'changed'])->assertForbidden();
        $this->get('/office/chat/browse')->assertInertia(fn ($p) => $p->where('channels', fn ($c) => collect($c)->firstWhere('id', $channel->id)['unread'] === 2));
        $this->post('/office/chat/apps/'.Webhook::sole()->id.'/renew');
        $this->postJson($url, ['text' => 'old address'])->assertNotFound();
    }

    public function test_calls_are_for_members_and_end_when_everybody_left(): void
    {
        [$owner, $member, $out] = [$this->person(), $this->person(), $this->person()];
        $channel = $this->channel($owner, [$member], 'private');
        $this->actingAs($out)->postJson("/office/chat/{$channel->id}/call")->assertForbidden();
        $id = $this->actingAs($owner)->postJson("/office/chat/{$channel->id}/call")->assertOk()->json('id');
        $this->actingAs($member)->postJson("/office/chat/{$channel->id}/call")->assertOk()->assertJsonPath('id', $id);
        $this->actingAs($out)->postJson("/office/chat/calls/{$id}/join")->assertForbidden();
        $message = Message::sole();
        $this->actingAs($member)->getJson("/office/chat/messages/{$message->id}")->assertJsonCount(2, 'call.people');
        $this->postJson("/office/chat/calls/{$id}/leave");
        $this->assertNull(Call::find($id)->ended_at);
        $this->actingAs($owner)->postJson("/office/chat/calls/{$id}/leave");
        $this->assertNotNull(Call::find($id)->ended_at);
        $this->postJson("/office/chat/calls/{$id}/join")->assertStatus(422);

        // A browser that crashed never says goodbye.
        $id = $this->postJson("/office/chat/{$channel->id}/call")->json('id');
        $this->travel(3)->minutes();
        $this->artisan('office:chat');
        $this->assertNotNull(Call::find($id)->ended_at);
    }

    public function test_any_single_emoji_is_a_reaction(): void
    {
        $owner = $this->person();
        $id = $this->say($owner, $this->channel($owner), 'x');

        foreach (['🇹🇿', '👨‍👩‍👧‍👦', '1️⃣', '☕', '🧑🏿‍💻'] as $emoji) {
            $this->postJson("/office/chat/messages/{$id}/react", ['emoji' => $emoji])->assertOk();
        }

        foreach (['a', '👍👍', '1', '<b>', ''] as $bad) {
            $this->postJson("/office/chat/messages/{$id}/react", ['emoji' => $bad])->assertStatus(422);
        }
    }

    public function test_devices_get_notifications_until_they_are_gone(): void
    {
        $me = $this->person();
        $this->actingAs($me);
        $key = $this->getJson('/office/push')->assertOk()->json('key');
        $this->assertSame($key, $this->getJson('/office/push')->json('key'));
        $this->assertStringNotContainsString('PRIVATE', $me->toJson());
        $device = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA']];
        $this->postJson('/office/push', [...$device, 'endpoint' => 'https://127.0.0.1/x'])->assertStatus(422);
        $this->postJson('/office/push', [...$device, 'endpoint' => 'https://evil.example/fcm.googleapis.com/'])->assertStatus(422);
        $this->postJson('/office/push', $device)->assertCreated();

        $note = new OfficeNotification('a', 'b', '/office');
        $this->assertContains(PushChannel::class, $note->via($me));
        $me->update(['dnd_until' => now()->addHour()]);
        $this->assertNotContains(PushChannel::class, $note->via($me));

        // The device belongs to whoever signed in on it last.
        $other = $this->person();
        $this->actingAs($other)->postJson('/office/push', $device)->assertCreated();
        $this->assertSame($other->id, PushSubscription::sole()->user_id);
        $this->actingAs($me)->deleteJson('/office/push', ['endpoint' => $device['endpoint']])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->actingAs($other)->deleteJson('/office/push', ['endpoint' => $device['endpoint']])->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }
}
