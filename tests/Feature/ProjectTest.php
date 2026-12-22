<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_website_enquiry_becomes_a_finished_task(): void
    {
        $manager = $this->person('Manager');
        $staff = $this->person();
        $this->post('/contact', ['name' => 'Asha', 'email' => 'asha@example.com', 'organization' => 'Asha Ltd', 'message' => 'We need a system'])->assertSessionHasNoErrors();
        $lead = Lead::sole();
        $this->assertSame('website', $lead->source);

        $this->actingAs($manager)->post("/office/leads/{$lead->id}/convert");
        $client = $lead->fresh()->client;
        $this->assertSame('Asha Ltd', $client->name);
        $this->post("/office/leads/{$lead->id}/convert");
        $this->assertDatabaseCount('clients', 1);

        $this->post('/office/projects', ['name' => 'Asha system', 'key' => 'ash', 'status' => 'active', 'client_id' => $client->id, 'member_ids' => [$staff->id]])->assertSessionHasNoErrors();
        $project = $client->projects()->sole();
        $channel = $project->channel;
        $this->assertEqualsCanonicalizing([$manager->id, $staff->id], $channel->members->pluck('id')->all());

        $this->actingAs($staff);
        $message = $this->postJson("/office/chat/{$channel->id}/messages", ['body' => 'Build login'])->json('id');
        $this->post("/office/chat/messages/{$message}/task", ['project_id' => $project->id, 'title' => 'Login'])->assertRedirect();
        $task = Task::sole();
        $this->assertSame(1, $task->number);
        $this->post("/office/tasks/{$task->id}/move", ['status' => 'done', 'order' => [$task->id]])->assertSessionHasNoErrors();
        $this->assertSame('done', $task->fresh()->status);
        $this->assertNotNull($task->fresh()->completed_at);
    }

    public function test_outsiders_cannot_reach_a_project(): void
    {
        Storage::fake('local');
        $member = $this->person();
        $project = $this->project($this->person('Manager'), [$member]);
        $this->actingAs($member)->post("/office/projects/{$project->id}/tasks", ['title' => 'A', 'status' => 'todo', 'priority' => 'low'])->assertSessionHasNoErrors();
        $task = Task::sole();
        $this->post("/office/tasks/{$task->id}/files", ['file' => UploadedFile::fake()->create('a.txt', 5)]);
        $file = $task->attachments()->sole();
        $this->get("/office/attachments/{$file->id}")->assertOk();
        $this->get("/office/tasks/{$task->id}")->assertOk();
        $this->put("/office/projects/{$project->id}", [])->assertForbidden();

        $this->actingAs($outsider = $this->person());
        $this->get("/office/projects/{$project->id}")->assertForbidden();
        $this->get("/office/tasks/{$task->id}")->assertForbidden();
        $this->post("/office/tasks/{$task->id}/comments", ['body' => 'x'])->assertForbidden();
        $this->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->post('/office/projects', ['name' => 'X', 'key' => 'X', 'status' => 'active'])->assertForbidden();
        $this->actingAs($member)->put("/office/tasks/{$task->id}", ['title' => 'A', 'status' => 'todo', 'priority' => 'low', 'assignee_id' => $outsider->id])->assertSessionHasErrors('assignee_id');
    }

    public function test_removing_a_member_removes_channel_access(): void
    {
        $manager = $this->person('Manager');
        $member = $this->person();
        $project = $this->project($manager, [$member]);
        $channel = $project->channel;
        $id = Message::create(['channel_id' => $channel->id, 'user_id' => $manager->id, 'body' => 'x'])->id;
        $this->actingAs($member)->getJson("/office/chat/messages/{$id}")->assertOk();
        $this->actingAs($manager)->put("/office/projects/{$project->id}", ['name' => 'Portal', 'key' => 'POR', 'status' => 'active', 'member_ids' => []])->assertSessionHasNoErrors();
        $this->actingAs($member)->getJson("/office/chat/messages/{$id}")->assertForbidden();
        $this->assertFalse(Channel::visibleTo($member)->whereKey($channel->id)->exists());
    }
}
