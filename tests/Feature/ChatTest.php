<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Truncates instead of using a transaction: InnoDB full-text search only sees committed rows. */
class ChatTest extends TestCase
{
    use DatabaseTruncation;

    /** What the migrations put in. The other tests count on it. */
    protected array $exceptTables = ['migrations', 'test_schema', 'contract_templates', 'sla_policies', 'ticket_replies', 'pipelines', 'pipeline_stages'];

    protected function tearDown(): void
    {
        // Nothing takes these rows back, so the next test class would find them.
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    private function channel(User $owner, string $type, array $members = []): Channel
    {
        $this->actingAs($owner)->post('/office/chat/channels', ['name' => "room-{$type}", 'type' => $type, 'member_ids' => array_map(fn ($u) => $u->id, $members)])->assertSessionHasNoErrors();

        return Channel::firstWhere('name', "room-{$type}");
    }

    public function test_private_channel_is_hidden_from_everyone_else_even_admins(): void
    {
        Storage::fake('local');
        [$owner, $outsider, $admin] = [$this->person(), $this->person(), $this->person('Admin')];
        $channel = $this->channel($owner, 'private');
        $id = $this->post("/office/chat/{$channel->id}/messages", ['body' => 'secretword', 'files' => [UploadedFile::fake()->create('plan.pdf', 10)]])->assertCreated()->json('id');
        $file = Message::find($id)->attachments()->first();
        $this->get("/office/attachments/{$file->id}")->assertOk();

        foreach ([$outsider, $admin] as $person) {
            $this->actingAs($person);
            $this->get("/office/chat/{$channel->id}")->assertForbidden();
            $this->getJson("/office/chat/{$channel->id}/messages")->assertForbidden();
            $this->getJson("/office/chat/messages/{$id}")->assertForbidden();
            $this->postJson("/office/chat/{$channel->id}/messages", ['body' => 'x'])->assertForbidden();
            $this->postJson("/office/chat/messages/{$id}/react", ['emoji' => '👍'])->assertForbidden();
            $this->post("/office/chat/{$channel->id}/join")->assertForbidden();
            $this->get("/office/attachments/{$file->id}")->assertForbidden();
            $this->getJson('/office/chat/search?q=secretword')->assertOk()->assertExactJson([]);
        }

        $this->actingAs($owner)->getJson('/office/chat/search?q=secretwo')->assertJsonCount(1);
        $this->getJson('/office/chat/search?q=plan.pdf')->assertJsonCount(1);
        $this->getJson("/office/chat/search?channel_id={$channel->id}&files=1")->assertJsonCount(1);
        $this->getJson("/office/chat/search?q=secretword&user_id={$outsider->id}")->assertJsonCount(0);
        $this->getJson('/office/chat/search?q=secretword&from='.today()->toDateString().'&to='.today()->toDateString())->assertJsonCount(1);
        $this->getJson('/office/chat/search?q=secretword&to='.today()->subDay()->toDateString())->assertJsonCount(0);
    }

    public function test_websocket_authorisation_follows_membership(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => 'a']);
        app()->forgetInstance(Broadcaster::class);
        require base_path('routes/channels.php');
        [$owner, $outsider] = [$this->person(), $this->person()];
        $channel = $this->channel($owner, 'private');
        $auth = fn ($name) => $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => $name]);

        $this->actingAs($owner);
        $auth("private-channel.{$channel->id}")->assertOk();
        $auth("private-App.Models.User.{$owner->id}")->assertOk();
        $this->actingAs($outsider);
        $auth("private-channel.{$channel->id}")->assertForbidden();
        $auth("private-App.Models.User.{$owner->id}")->assertForbidden();
    }

    public function test_mentions_threads_and_unread_counts(): void
    {
        Notification::fake();
        [$owner, $other, $third] = [$this->person(attributes: ['name' => 'Ana One']), $this->person(attributes: ['name' => 'Ben Two']), $this->person(attributes: ['name' => 'Ben Twofold'])];
        $channel = $this->channel($owner, 'public', [$other, $third]);
        $root = $this->postJson("/office/chat/{$channel->id}/messages", ['body' => 'Hi @ben two, look'])->assertCreated()->json('id');
        Notification::assertSentTo($other, OfficeNotification::class);
        Notification::assertNotSentTo($third, OfficeNotification::class);

        $this->actingAs($other);
        $this->get("/office/chat/{$channel->id}")->assertInertia(fn ($p) => $p->where('channels', fn ($c) => collect($c)->firstWhere('id', $channel->id)['unread'] === 1));
        $this->postJson("/office/chat/{$channel->id}/read")->assertOk();
        $this->get("/office/chat/{$channel->id}")->assertInertia(fn ($p) => $p->where('channels', fn ($c) => collect($c)->firstWhere('id', $channel->id)['unread'] === 0));
        $this->postJson("/office/chat/{$channel->id}/messages", ['body' => 'reply', 'parent_id' => $root])->assertCreated();
        Notification::assertSentTo($owner, OfficeNotification::class);
        $this->getJson("/office/chat/{$channel->id}/messages?parent={$root}")->assertJsonCount(1);
        $this->getJson("/office/chat/{$channel->id}/messages")->assertJsonCount(1)->assertJsonPath('0.replies_count', 1);
    }

    public function test_only_the_author_edits_and_reactions_toggle(): void
    {
        [$owner, $other] = [$this->person(), $this->person()];
        $channel = $this->channel($owner, 'public', [$other]);
        $id = $this->postJson("/office/chat/{$channel->id}/messages", ['body' => 'one'])->json('id');
        $this->actingAs($other)->patchJson("/office/chat/messages/{$id}", ['body' => 'changed'])->assertForbidden();
        $this->deleteJson("/office/chat/messages/{$id}")->assertForbidden();
        $this->postJson("/office/chat/messages/{$id}/react", ['emoji' => '👍'])->assertJsonPath('reactions.0.user_ids', [$other->id]);
        $this->postJson("/office/chat/messages/{$id}/react", ['emoji' => '🎉'])->assertJsonCount(2, 'reactions');
        $this->postJson("/office/chat/messages/{$id}/react", ['emoji' => '👍'])->assertJsonCount(1, 'reactions');
        $this->actingAs($owner)->deleteJson("/office/chat/messages/{$id}")->assertOk();
        $this->getJson("/office/chat/{$channel->id}/messages")->assertExactJson([]);
    }

    public function test_direct_conversations_are_reused(): void
    {
        [$a, $b] = [$this->person(), $this->person()];
        $this->actingAs($a)->post('/office/chat/direct', ['user_ids' => [$b->id]])->assertRedirect();
        $this->actingAs($b)->post('/office/chat/direct', ['user_ids' => [$a->id]])->assertRedirect();
        $this->assertSame(1, Channel::where('type', 'dm')->count());
    }
}
