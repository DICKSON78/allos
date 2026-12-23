<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\TaskService;
use App\Support\Mentions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function __construct(private TaskService $tasks) {}

    public function mine(Request $request): Response
    {
        $user = $request->user();
        $view = in_array($request->query('view'), ['created', 'following'], true) ? $request->query('view') : 'assigned';

        $current = fn ($q) => $q->visibleTo($user)->where('status', '!=', 'archived')->where('is_template', false);
        $tasks = Task::with('project', 'assignee:id,name', 'checklist:id,task_id,title,done', 'blockers:id,number,title,status')
            ->whereHas('project', $current)
            ->when($view === 'assigned', fn ($q) => $q->where('assignee_id', $user->id))
            ->when($view === 'created', fn ($q) => $q->where('creator_id', $user->id))
            ->when($view === 'following', fn ($q) => $q->whereHas('watchers', fn ($w) => $w->whereKey($user->id)))
            ->where(fn ($q) => $q->where('status', '!=', 'done')->orWhere('completed_at', '>=', now()->subWeek()))
            ->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('id')->limit(500)->get();
        $work = $tasks->pluck('project')->unique('id')->mapWithKeys(fn ($p) => [$p->id => $user->can('contribute', $p)]);
        $mine = Project::where($current)->whereHas('tasks', fn ($q) => $q->where('assignee_id', $user->id))->withCount([
            'tasks as all' => fn ($q) => $q->where('assignee_id', $user->id),
            'tasks as done' => fn ($q) => $q->where('assignee_id', $user->id)->where('status', 'done'),
            'tasks as late' => fn ($q) => $q->where('assignee_id', $user->id)->where('status', '!=', 'done')->whereDate('due_on', '<', today()),
            'tasks as week' => fn ($q) => $q->where('assignee_id', $user->id)->where('status', 'done')->where('completed_at', '>=', now()->subWeek()),
        ])->orderBy('name')->get();

        return Inertia::render('office/tasks/mine', [
            'view' => $view,
            'tasks' => $tasks->map(fn ($t) => [...$t->toArray(), 'project' => $t->project->only('id', 'name', 'key'), 'can_tick' => $work[$t->project_id]]),
            'progress' => $mine->map->only('id', 'name', 'key', 'all', 'done', 'late', 'week'),
        ]);
    }

    public function show(Request $request, Task $task): Response
    {
        $this->authorize('view', $task->project);
        $short = 'id,project_id,number,title,status';

        return Inertia::render('office/tasks/show', [
            'task' => $task->load('project:id,name,key,status,owner_id', 'project.members:id,name', 'project.milestones:id,project_id,name', 'project.labels:id,project_id,name,color', 'sprint:id,name,status', 'milestone:id,name', 'assignee:id,name', 'creator:id,name',
                'checklist', 'attachments.user:id,name', 'comments.user:id,name', 'timeLogs.user:id,name', 'activities.user:id,name', 'labels:id,name,color', "parent:{$short}", "blockers:{$short}", "blocking:{$short}", 'subtasks.assignee:id,name', 'watchers:id,name', 'message:id,channel_id'),
            'sprints' => $task->project->sprints()->where(fn ($q) => $q->where('status', '!=', 'closed')->orWhere('id', $task->sprint_id))->orderBy('starts_on')->get(['id', 'name']),
            'others' => $task->project->tasks()->whereKeyNot($task->id)->orderByDesc('number')->get(['id', 'number', 'title', 'status', 'parent_id']),
            'canContribute' => $request->user()->can('contribute', $task->project),
            'canManage' => $request->user()->can('manage', $task->project),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $this->tasks->create($project, $this->validated($request, $project), $request->user()->id);

        return $this->done('Task created.');
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $this->tasks->update($task, $this->validated($request, $task->project, $task));

        return $this->done('Task updated.');
    }

    /** A tick, or a new status from a list. The task goes to the end of its new column. */
    public function status(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $status = $request->validate(['status' => ['required', Rule::in(Task::STATUSES)]])['status'];

        if ($status !== $task->status) {
            $this->tasks->update($task, ['status' => $status, 'position' => (int) $task->project->tasks()->where('status', $status)->max('position') + 1]);
        }

        return $status === 'done' ? $this->done('Task finished.') : back();
    }

    /** Kanban drag: new status plus the full order of the target column. */
    public function move(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $data = $request->validate([
            'status' => ['required', Rule::in(Task::STATUSES)],
            'order' => ['required', 'array', 'max:5000'],
            'order.*' => ['integer'],
        ]);

        DB::transaction(function () use ($task, $data) {
            $this->tasks->update($task, ['status' => $data['status']]);

            foreach ($data['order'] as $position => $id) {
                Task::where('project_id', $task->project_id)->where('status', $data['status'])->whereKey($id)->update(['position' => $position]);
            }
        });

        return back();
    }

    /** The same change for several tasks at once. */
    public function bulk(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $field = $request->validate(['field' => ['required', Rule::in(['status', 'priority', 'assignee_id', 'sprint_id', 'milestone_id', 'delete'])]])['field'];
        $rules = $this->rules($project)[$field] ?? ['nullable'];
        $data = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer'], 'value' => $rules]);
        $tasks = $project->tasks()->whereKey($data['ids'])->get()->each->setRelation('project', $project);

        if ($field === 'delete') {
            $this->authorize('manage', $project);
        }

        DB::transaction(function () use ($tasks, $field, $data) {
            foreach ($tasks as $task) {
                $field === 'delete' ? $this->tasks->remove($task) : $this->tasks->update($task, [$field => $data['value'] ?? null]);
            }
        });

        return $this->done($field === 'delete' ? 'Tasks deleted.' : 'Tasks updated.');
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        abort_unless($task->creator_id === $request->user()->id || $request->user()->can('manage', $task->project), 403);
        $this->authorize('contribute', $task->project);
        $this->tasks->remove($task);

        return $this->done('Task deleted.', "/office/projects/{$task->project_id}");
    }

    /** Followers hear about comments on the task. */
    public function watch(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('view', $task->project);
        $on = $task->watchers()->toggle([$request->user()->id])['attached'];

        return $this->done($on ? 'You follow this task.' : 'You no longer follow this task.');
    }

    public function comment(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $user = $request->user();
        $comment = $task->comments()->create([...$request->validate(['body' => ['required', 'string', 'max:5000']]), 'user_id' => $user->id]);
        $members = $task->project->members()->whereNull('deactivated_at')->whereKeyNot($user->id)->get();
        $mentioned = Mentions::in($comment->body, $members);
        $task->watchers()->syncWithoutDetaching([$user->id, ...$mentioned->pluck('id')]);
        $follow = [$task->assignee_id, $task->creator_id, ...$task->watchers()->pluck('users.id')];

        Notification::send($mentioned, new OfficeNotification("{$user->name} mentioned you", mb_strimwidth("{$task->title}: {$comment->body}", 0, 140, '…'), $task->url(), mail: true));
        Notification::send($members->whereIn('id', $follow)->diff($mentioned), new OfficeNotification('New comment', "{$user->name} commented on {$task->title}.", $task->url()));

        return $this->done('Comment added.');
    }

    public function updateComment(Request $request, Task $task, int $comment): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $comment = $task->comments()->where('user_id', $request->user()->id)->findOrFail($comment);
        $comment->update([...$request->validate(['body' => ['required', 'string', 'max:5000']]), 'edited_at' => now()]);

        return $this->done('Comment updated.');
    }

    public function destroyComment(Request $request, Task $task, int $comment): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $this->ownOrManage($request->user(), $task->project, $comment = $task->comments()->findOrFail($comment));
        $comment->delete();

        return $this->done('Comment removed.');
    }

    public function addChecklistItem(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $task->checklist()->create($request->validate(['title' => ['required', 'string', 'max:255']]));

        return back();
    }

    public function toggleChecklistItem(Task $task, int $item): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $item = $task->checklist()->findOrFail($item);
        $item->update(['done' => ! $item->done]);

        return back();
    }

    public function removeChecklistItem(Task $task, int $item): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $task->checklist()->findOrFail($item)->delete();

        return back();
    }

    public function attach(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]]);
        $task->attach($request->file('file'), $request->user()->id);

        return $this->done('File uploaded.');
    }

    public function detach(Request $request, Task $task, int $file): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $file = $task->attachments()->findOrFail($file);
        abort_unless($file->user_id === $request->user()->id || $request->user()->can('manage', $task->project), 403);
        AttachmentController::remove($file);

        return $this->done('File removed.');
    }

    private function ownOrManage(User $user, Project $project, TaskComment $row): void
    {
        abort_unless($row->user_id === $user->id || $user->can('manage', $project), 403);
    }

    private function rules(Project $project, ?Task $task = null): array
    {
        $inProject = fn (string $table) => Rule::exists($table, 'id')->where('project_id', $project->id);

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'kind' => ['sometimes', Rule::in(Task::KINDS)],
            'status' => ['required', Rule::in(Task::STATUSES)],
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
            'starts_on' => ['sometimes', 'nullable', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'repeats' => ['sometimes', 'nullable', Rule::in(Task::REPEATS)],
            'estimate_hours' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:10000'],
            'assignee_id' => ['nullable', Rule::exists('project_user', 'user_id')->where('project_id', $project->id)->whereNot('role', 'viewer')],
            'milestone_id' => ['nullable', $inProject('milestones')],
            'sprint_id' => ['sometimes', 'nullable', $inProject('sprints')],
            // One level of subtasks: the parent stands on its own, and so does not have a parent itself.
            'parent_id' => ['sometimes', 'nullable', $inProject('tasks')->whereNull('parent_id')->whereNot('id', $task?->id ?? 0),
                function (string $name, mixed $value, \Closure $fail) use ($task) {
                    if ($value && $task?->subtasks()->exists()) {
                        $fail('This task has subtasks, so it cannot be a subtask itself.');
                    }
                }],
            'label_ids' => ['sometimes', 'array'], 'label_ids.*' => [$inProject('labels')],
            'blocker_ids' => ['sometimes', 'array'], 'blocker_ids.*' => [$inProject('tasks')],
        ];
    }

    private function validated(Request $request, Project $project, ?Task $task = null): array
    {
        $data = $request->validate($this->rules($project, $task), ['assignee_id.exists' => 'The assignee must work on the project.']);

        if (array_key_exists('estimate_hours', $data)) {
            $data['estimate_minutes'] = (int) round(((float) $data['estimate_hours']) * 60);
            unset($data['estimate_hours']);
        }

        return $data;
    }
}
