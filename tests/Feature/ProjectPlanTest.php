<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskTimer;
use App\Models\TimeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class ProjectPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $staff;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = $this->person('Manager');
        $this->staff = $this->person('Staff', ['name' => 'Juma Ali']);
        $this->project = $this->project($this->manager, [$this->staff]);
    }

    private function task(string $title, array $more = []): Task
    {
        $this->post("/office/projects/{$this->project->id}/tasks", ['title' => $title, 'status' => 'todo', 'priority' => 'medium', ...$more])->assertSessionHasNoErrors();

        return Task::latest('id')->first();
    }

    private function moveTo(Task $task, string $status)
    {
        return $this->post("/office/tasks/{$task->id}/move", ['status' => $status, 'order' => [$task->id]]);
    }

    public function test_tasks_wait_for_blockers_and_subtasks(): void
    {
        $first = $this->task('Design');
        $second = $this->task('Build', ['blocker_ids' => [$first->id], 'assignee_id' => $this->staff->id]);
        $part = $this->task('Build menu', ['parent_id' => $second->id]);
        $this->moveTo($second, 'done')->assertSessionHasErrors('status');
        $this->put("/office/tasks/{$first->id}", ['title' => 'Design', 'status' => 'todo', 'priority' => 'low', 'blocker_ids' => [$second->id]])->assertSessionHasErrors('blocker_ids');
        $this->put("/office/tasks/{$second->id}", ['title' => 'Build', 'status' => 'todo', 'priority' => 'low', 'parent_id' => $first->id])->assertSessionHasErrors('parent_id');
        $this->post("/office/projects/{$this->project->id}/tasks", ['title' => 'x', 'status' => 'todo', 'priority' => 'low', 'parent_id' => $part->id])->assertSessionHasErrors('parent_id');

        $this->moveTo($first, 'done')->assertSessionHasNoErrors();
        $this->assertSame('You can start', $this->staff->notifications()->where('data', 'like', '%no longer waits%')->sole()->data['title']);
        $this->moveTo($second, 'done')->assertSessionHasErrors('status');
        $this->moveTo($part, 'done')->assertSessionHasNoErrors();
        $this->moveTo($second, 'done')->assertSessionHasNoErrors();
        // The channel hears about finished work.
        $this->assertSame(3, $this->project->channel->messages()->where('body', 'like', '✅%')->count());
        $this->get("/office/projects/{$this->project->id}")->assertInertia(fn (Page $p) => $p->has('tasks', 3)->where('tasks.1.blockers.0.id', $first->id)->where('tasks.2.parent.id', $second->id));
        $this->get("/office/tasks/{$second->id}")->assertOk();
        $this->assertStringContainsString('POR-3', $this->get("/office/projects/{$this->project->id}/export")->streamedContent());
    }

    public function test_people_tick_their_tasks_and_the_project_shows_its_pace(): void
    {
        $this->travelTo('2027-03-01 09:00');
        $this->project->update(['status' => 'active', 'starts_on' => '2027-03-01', 'due_on' => '2027-03-31']);
        $tasks = collect(['Menu', 'Form', 'Report', 'Login'])->map(fn ($n) => $this->task($n, ['assignee_id' => $this->staff->id, 'due_on' => '2027-03-25']));
        $tasks[0]->checklist()->create(['title' => 'Draw']);
        $pace = fn () => $this->get("/office/projects/{$this->project->id}")->viewData('page')['props']['pace'];
        $this->assertSame(['moving', 0, 4], [$pace()['state'], $pace()['done'], $pace()['all']]);

        $this->travelTo('2027-03-04 09:00');
        $this->actingAs($this->staff)->put("/office/tasks/{$tasks[0]->id}/status", ['status' => 'done'])->assertSessionHasNoErrors();
        $this->assertNotNull($tasks[0]->fresh()->completed_at);
        $this->assertSame('Task finished', $this->manager->notifications()->where('data', 'like', '%finished Menu%')->sole()->data['title']);
        $this->get('/office/my-tasks')->assertInertia(fn (Page $p) => $p->has('tasks', 4)->where('tasks.0.can_tick', true)->has('tasks.0.checklist', 1)
            ->where('progress.0.done', 1)->where('progress.0.all', 4)->where('progress.0.week', 1)->missing('tasks.0.project.budget'));
        $this->assertSame(['moving', 1], [$pace()['state'], $pace()['week']]);

        $this->travelTo('2027-03-12 09:00');
        $this->assertSame(['not_moving', 'No task has moved for 8 days.'], [$pace()['state'], $pace()['reason']]);
        $this->put("/office/tasks/{$tasks[1]->id}/status", ['status' => 'in_progress']);
        $this->assertSame('moving', $pace()['state']);
        $tasks[1]->update(['due_on' => '2027-03-10']);
        $this->assertSame(['behind', '1 task is past its date.'], [$pace()['state'], $pace()['reason']]);
        $tasks[1]->update(['due_on' => null]);
        $this->travelTo('2027-03-18 09:00');
        $this->assertSame(['behind', 57], [$pace()['state'], $pace()['expected']]);
        $tasks->each(fn ($t) => $this->put("/office/tasks/{$t->id}/status", ['status' => 'done']));
        $this->assertSame('finished', $pace()['state']);
        $this->get('/office/projects')->assertInertia(fn (Page $p) => $p->where('projects.0.pace.state', 'finished')->missing('projects.0.budget'));

        // A tick can be taken back, and people outside the work cannot tick.
        $this->put("/office/tasks/{$tasks[0]->id}/status", ['status' => 'in_progress']);
        $this->assertNull($tasks[0]->fresh()->completed_at);
        $this->put("/office/tasks/{$tasks[0]->id}/status", ['status' => 'gone'])->assertSessionHasErrors('status');
        $this->actingAs($this->person())->put("/office/tasks/{$tasks[0]->id}/status", ['status' => 'done'])->assertForbidden();
        $this->project->members()->updateExistingPivot($this->staff->id, ['role' => 'viewer']);
        $this->actingAs($this->staff)->put("/office/tasks/{$tasks[0]->id}/status", ['status' => 'done'])->assertForbidden();
        $this->get('/office/my-tasks')->assertInertia(fn (Page $p) => $p->where('tasks.0.can_tick', false));
    }

    public function test_sprint_from_plan_to_close(): void
    {
        $base = "/office/projects/{$this->project->id}/sprints";
        $data = ['goal' => 'Login works', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString()];
        $this->post($base, ['name' => 'Sprint 1', ...$data])->assertSessionHasNoErrors();
        $this->post($base, ['name' => 'Sprint 2', ...$data])->assertSessionHasNoErrors();
        [$one, $two] = $this->project->sprints()->orderBy('id')->get()->all();
        $a = $this->task('A', ['sprint_id' => $one->id, 'estimate_hours' => 1.5]);
        $b = $this->task('B', ['sprint_id' => $one->id]);
        $this->assertSame(90, $a->estimate_minutes);
        $this->post("{$base}/{$one->id}/start")->assertSessionHasNoErrors();
        $this->post("{$base}/{$two->id}/start")->assertSessionHasErrors('sprint');
        $this->moveTo($a, 'done');
        $this->post("{$base}/{$one->id}/close", ['next_id' => $two->id])->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [$one->fresh()->done_count, $one->fresh()->total_count]);
        $this->assertSame([$one->id, $two->id], [$a->fresh()->sprint_id, $b->fresh()->sprint_id]);
        $this->delete("{$base}/{$one->id}")->assertNotFound();
        $this->actingAs($this->staff)->post($base, ['name' => 'X', ...$data])->assertForbidden();
    }

    public function test_labels_milestones_risks_and_status_reports(): void
    {
        $base = "/office/projects/{$this->project->id}";
        $this->post("{$base}/labels", ['name' => 'Backend', 'color' => 'blue'])->assertSessionHasNoErrors();
        $this->post("{$base}/labels", ['name' => 'Backend', 'color' => 'red'])->assertSessionHasErrors('name');
        $label = $this->project->labels()->sole();
        $task = $this->task('API', ['label_ids' => [$label->id]]);
        $this->assertTrue($task->labels->contains($label));
        // A change that does not mention labels leaves them alone.
        $this->put("/office/tasks/{$task->id}", ['title' => 'API', 'status' => 'review', 'priority' => 'high'])->assertSessionHasNoErrors();
        $this->assertSame(1, $task->labels()->count());
        $this->put("{$base}/labels/{$label->id}", ['name' => 'Server', 'color' => 'green'])->assertSessionHasNoErrors();
        $this->post("{$base}/milestones", ['name' => 'Beta', 'due_on' => '2027-01-10'])->assertSessionHasNoErrors();
        $m = $this->project->milestones()->sole();
        $this->put("{$base}/milestones/{$m->id}", ['name' => 'Beta 2'])->assertSessionHasNoErrors();
        $this->post("{$base}/milestones/{$m->id}/toggle");
        $this->assertNotNull($m->fresh()->completed_at);
        $risk = ['title' => 'Late data', 'likelihood' => 2, 'impact' => 3, 'status' => 'open', 'owner_id' => $this->staff->id];
        $this->post("{$base}/risks", $risk)->assertSessionHasNoErrors();
        $this->post("{$base}/risks", [...$risk, 'impact' => 9])->assertSessionHasErrors('impact');
        $this->put("{$base}/risks/".$this->project->risks()->sole()->id, [...$risk, 'status' => 'closed'])->assertSessionHasNoErrors();
        $this->post("{$base}/updates", ['health' => 'at_risk', 'body' => 'We wait for data.'])->assertSessionHasNoErrors();
        $this->assertSame('at_risk', $this->project->fresh()->health);
        $this->assertTrue($this->project->channel->messages()->where('body', 'like', '%We wait for data.%')->exists());
        $this->assertSame(1, $this->staff->notifications()->where('data', 'like', '%We wait%')->count());
        $this->delete("{$base}/updates/".$this->project->updates()->sole()->id);
        $this->assertNull($this->project->fresh()->health);
    }

    public function test_roles_inside_a_project(): void
    {
        $task = $this->task('A');
        $url = "/office/projects/{$this->project->id}/members/{$this->staff->id}";
        $this->put($url, ['role' => 'viewer'])->assertSessionHasNoErrors();
        $this->put("/office/tasks/{$task->id}", ['title' => 'A', 'status' => 'todo', 'priority' => 'low', 'assignee_id' => $this->staff->id])->assertSessionHasErrors('assignee_id');
        $this->actingAs($this->staff);
        $this->get("/office/tasks/{$task->id}")->assertOk();
        $this->post("/office/tasks/{$task->id}/comments", ['body' => 'Hi'])->assertForbidden();
        $this->get("/office/projects/{$this->project->id}")->assertInertia(fn (Page $p) => $p->where('money', null)->missing('project.budget')->where('canContribute', false));
        $this->put($url, ['role' => 'lead'])->assertForbidden();
        $this->actingAs($this->manager)->put($url, ['role' => 'lead']);
        // Saving the project keeps the role.
        $this->put("/office/projects/{$this->project->id}", ['name' => 'Portal', 'key' => 'POR', 'status' => 'active', 'budget' => '5,000,000', 'hour_cost' => '20,000', 'member_ids' => [$this->staff->id]])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post("/office/projects/{$this->project->id}/milestones", ['name' => 'Mine'])->assertSessionHasNoErrors();
        $this->get("/office/projects/{$this->project->id}")->assertInertia(fn (Page $p) => $p->where('project.budget', 5000000)->where('canManage', true));
    }

    public function test_time_timer_and_money(): void
    {
        $this->project->update(['hour_cost' => 20000, 'budget' => 1000000]);
        $task = $this->task('A', ['assignee_id' => $this->staff->id, 'estimate_hours' => 8, 'due_on' => today()->toDateString()]);
        $other = $this->task('B', ['assignee_id' => $this->staff->id]);
        $this->actingAs($this->staff)->post("/office/tasks/{$task->id}/timer")->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $task->fresh()->status);
        $this->travel(90)->minutes();
        $this->get('/office/my-tasks')->assertInertia(fn (Page $p) => $p->where('timer.task_id', $task->id)->has('tasks', 2));
        $this->post("/office/tasks/{$other->id}/timer");
        $this->assertSame(90, TimeLog::sole()->minutes);
        $this->travel(5)->minutes();
        $this->post('/office/timer/stop');
        $this->assertSame(0, TaskTimer::count());
        $log = TimeLog::where('task_id', $other->id)->sole();
        $this->put("/office/tasks/{$other->id}/time/{$log->id}", ['hours' => 1.5, 'worked_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->get('/office/project-time')->assertInertia(fn (Page $p) => $p->has('logs.data', 2)->where('people.0.minutes', 180));
        $this->get('/office/workload')->assertForbidden();
        $this->actingAs($this->person())->get('/office/project-time')->assertInertia(fn (Page $p) => $p->has('logs.data', 0));
        $this->put("/office/tasks/{$other->id}/time/{$log->id}", ['hours' => 1, 'worked_on' => today()->toDateString()])->assertForbidden();

        Expense::create(['user_id' => $this->staff->id, 'project_id' => $this->project->id, 'category' => 'transport', 'description' => 'Bus', 'amount' => 15000, 'currency' => 'TZS', 'spent_on' => today(), 'status' => 'approved']);
        $this->actingAs($this->manager)->get("/office/projects/{$this->project->id}")->assertInertia(fn (Page $p) => $p->where('money.labour', 60000)->where('money.expenses.TZS', 15000));
        $this->get('/office/workload')->assertInertia(fn (Page $p) => $p->where('people.0.id', $this->staff->id)->where('people.0.planned', 390)->etc());
        $this->assertStringContainsString('Juma Ali', $this->get('/office/project-time/export')->streamedContent());
    }

    public function test_comments_mentions_and_following(): void
    {
        $task = $this->task('A');
        $this->post("/office/tasks/{$task->id}/comments", ['body' => 'Please look, @Juma Ali.']);
        $this->assertSame(1, $this->staff->notifications()->where('data', 'like', '%mentioned you%')->count());
        $comment = $task->comments()->sole();
        $this->actingAs($this->staff)->put("/office/tasks/{$task->id}/comments/{$comment->id}", ['body' => 'x'])->assertNotFound();
        $this->delete("/office/tasks/{$task->id}/comments/{$comment->id}")->assertForbidden();
        $this->get('/office/my-tasks?view=following')->assertInertia(fn (Page $p) => $p->has('tasks', 1));
        $this->post("/office/tasks/{$task->id}/watch");
        $this->actingAs($this->manager)->post("/office/tasks/{$task->id}/comments", ['body' => 'More']);
        $this->assertSame(1, $this->staff->notifications()->where('data', 'like', '%A%omment%')->count() + $this->staff->notifications()->where('data', 'like', '%mentioned you%')->count());
        $this->put("/office/tasks/{$task->id}/comments/{$comment->id}", ['body' => 'Better'])->assertSessionHasNoErrors();
        $this->assertNotNull($comment->fresh()->edited_at);
        $this->delete("/office/tasks/{$task->id}/comments/{$comment->id}")->assertSessionHasNoErrors();
    }

    public function test_repeating_task_and_bulk_changes(): void
    {
        $task = $this->task('Weekly report', ['due_on' => '2027-01-08', 'repeats' => 'weekly', 'assignee_id' => $this->manager->id]);
        $task->checklist()->create(['title' => 'Send', 'done' => true]);
        $this->moveTo($task, 'done');
        $next = Task::latest('id')->first();
        $this->assertSame(['2027-01-15', 'weekly', 'todo', false], [$next->due_on->toDateString(), $next->repeats, $next->status, $next->checklist()->sole()->done]);
        $this->assertNull($task->fresh()->repeats);

        $b = $this->task('B');
        $url = "/office/projects/{$this->project->id}/tasks/bulk";
        $this->post($url, ['ids' => [$next->id, $b->id], 'field' => 'priority', 'value' => 'urgent'])->assertSessionHasNoErrors();
        $this->assertSame(2, Task::where('priority', 'urgent')->count());
        $this->post($url, ['ids' => [$b->id], 'field' => 'assignee_id', 'value' => $this->person()->id])->assertSessionHasErrors('value');
        $this->actingAs($this->staff)->post($url, ['ids' => [$b->id], 'field' => 'delete'])->assertForbidden();
        $this->actingAs($this->manager)->post($url, ['ids' => [$b->id], 'field' => 'delete'])->assertSessionHasNoErrors();
        $this->assertNull($b->fresh());
    }

    public function test_copy_a_plan_and_delete_a_project(): void
    {
        Storage::fake('local');
        $this->project->update(['starts_on' => '2027-01-01', 'is_template' => true]);
        $a = $this->task('A', ['due_on' => '2027-01-05']);
        $b = $this->task('B', ['blocker_ids' => [$a->id], 'parent_id' => null]);
        $this->task('C', ['parent_id' => $b->id]);
        $this->post('/office/projects', ['name' => 'Copy', 'key' => 'CPY', 'status' => 'planning', 'starts_on' => '2027-02-01', 'copy_from' => $this->project->id])->assertSessionHasNoErrors();
        $copy = Project::firstWhere('key', 'CPY');
        $tasks = $copy->tasks()->with('blockers')->orderBy('number')->get();
        $this->assertSame('2027-02-05', $tasks[0]->due_on->toDateString());
        $this->assertSame([$tasks[0]->id], $tasks[1]->blockers->modelKeys());
        $this->assertSame($tasks[1]->id, $tasks[2]->parent_id);

        $this->post("/office/projects/{$copy->id}/files", ['file' => UploadedFile::fake()->create('plan.pdf', 5)])->assertSessionHasNoErrors();
        $file = $copy->attachments()->sole();
        $this->get("/office/attachments/{$file->id}")->assertOk();
        $this->actingAs($this->staff)->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->actingAs($this->manager)->delete("/office/projects/{$copy->id}", ['key' => 'no'])->assertSessionHasErrors('key');
        $this->delete("/office/projects/{$copy->id}", ['key' => 'CPY'])->assertSessionHasNoErrors()->assertRedirect('/office/projects');
        $this->assertNull($copy->fresh());
        Storage::disk('local')->assertMissing($file->path);

        $a->timeLogs()->create(['user_id' => $this->staff->id, 'minutes' => 5, 'worked_on' => today()]);
        $this->delete("/office/projects/{$this->project->id}", ['key' => 'POR'])->assertSessionHasErrors('key');
    }
}
