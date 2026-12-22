<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function mine(Request $request): Response
    {
        return Inertia::render('office/tasks/mine', [
            'tasks' => Task::with('project:id,name,key')->where('assignee_id', $request->user()->id)
                ->where(fn ($q) => $q->where('status', '!=', 'done')->orWhere('completed_at', '>=', now()->subWeek()))
                ->orderByRaw('due_on IS NULL')->orderBy('due_on')->orderBy('id')->get(),
        ]);
    }

    public function show(Request $request, Task $task): Response
    {
        $this->authorize('view', $task->project);

        return Inertia::render('office/tasks/show', [
            'task' => $task->load('project:id,name,key,status,owner_id', 'project.members:id,name', 'project.milestones:id,project_id,name', 'assignee:id,name', 'creator:id,name', 'checklist', 'attachments.user:id,name', 'comments.user:id,name', 'timeLogs.user:id,name', 'activities.user:id,name'),
            'canContribute' => $request->user()->can('contribute', $task->project),
        ]);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $task = self::createTask($project, $this->validated($request, $project), $request->user()->id);
        $this->notifyAssignee($task);

        return $this->done('Task created.');
    }

    public static function createTask(Project $project, array $data, int $creatorId): Task
    {
        return DB::transaction(function () use ($project, $data, $creatorId) {
            $locked = Project::lockForUpdate()->findOrFail($project->id);
            $locked->increment('task_counter');
            $status = $data['status'] ?? 'todo';
            $task = $locked->tasks()->create([
                ...$data,
                'number' => $locked->task_counter,
                'creator_id' => $creatorId,
                'position' => (int) $locked->tasks()->where('status', $status)->max('position') + 1,
                'completed_at' => $status === 'done' ? now() : null,
            ]);
            $task->record('created the task');
            $locked->record("created {$locked->key}-{$task->number} {$task->title}");

            return $task;
        });
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $data = $this->validated($request, $task->project);
        $previousAssignee = $task->assignee_id;
        $previousStatus = $task->status;
        $task->update([...$data, ...$this->completion($task, $data['status'])]);
        $this->recordStatus($task, $previousStatus);

        if ($task->assignee_id !== $previousAssignee) {
            $this->notifyAssignee($task);
        }

        return $this->done('Task updated.');
    }

    /** Kanban drag: new status plus the full order of the target column. */
    public function move(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $data = $request->validate([
            'status' => ['required', Rule::in(Task::STATUSES)],
            'order' => ['required', 'array', 'max:1000'],
            'order.*' => ['integer'],
        ]);
        $previous = $task->status;

        DB::transaction(function () use ($task, $data) {
            $task->update(['status' => $data['status'], ...$this->completion($task, $data['status'])]);

            foreach ($data['order'] as $position => $id) {
                Task::where('project_id', $task->project_id)->where('status', $data['status'])->whereKey($id)->update(['position' => $position]);
            }
        });
        $this->recordStatus($task, $previous);

        return back();
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        abort_unless($task->creator_id === $request->user()->id || $request->user()->can('manage', $task->project), 403);
        $this->authorize('contribute', $task->project);
        $project = $task->project;
        $project->record("deleted {$project->key}-{$task->number} {$task->title}");
        AttachmentController::purge($task);
        $task->delete();

        return $this->done('Task deleted.', "/office/projects/{$project->id}");
    }

    public function comment(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $task->comments()->create([...$request->validate(['body' => ['required', 'string', 'max:5000']]), 'user_id' => $request->user()->id]);

        $people = $task->project->members()->whereIn('users.id', array_filter([$task->assignee_id, $task->creator_id]))->whereKeyNot($request->user()->id)->get();
        Notification::send($people, new OfficeNotification('New comment', "{$request->user()->name} commented on {$task->title}.", $task->url()));

        return $this->done('Comment added.');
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

    public function logTime(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $data = $request->validate([
            'hours' => ['required', 'numeric', 'min:0.05', 'max:24'],
            'worked_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $task->timeLogs()->create(['user_id' => $request->user()->id, 'minutes' => (int) round($data['hours'] * 60), 'worked_on' => $data['worked_on'], 'note' => $data['note'] ?? null]);

        return $this->done('Time logged.');
    }

    public function destroyTime(Request $request, Task $task, int $log): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $log = $task->timeLogs()->findOrFail($log);
        abort_unless($log->user_id === $request->user()->id || $request->user()->can('manage', $task->project), 403);
        $log->delete();

        return $this->done('Time removed.');
    }

    public function attach(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]]);
        $task->attach($request->file('file'), $request->user()->id);

        return $this->done('File uploaded.');
    }

    private function completion(Task $task, string $status): array
    {
        return ['completed_at' => $status === 'done' ? ($task->completed_at ?? now()) : null];
    }

    private function recordStatus(Task $task, string $previous): void
    {
        if ($task->status === $previous) {
            return;
        }

        $label = str_replace('_', ' ', $task->status);
        $task->record("moved the task to {$label}");
        $task->project->record("moved {$task->project->key}-{$task->number} to {$label}");
    }

    private function notifyAssignee(Task $task): void
    {
        if ($task->assignee_id && $task->assignee_id !== auth()->id()) {
            $task->load('assignee')->assignee->notify(new OfficeNotification('Task assigned to you', $task->title, $task->url(), mail: true));
        }
    }

    private function validated(Request $request, Project $project): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(Task::STATUSES)],
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
            'due_on' => ['nullable', 'date'],
            'assignee_id' => ['nullable', Rule::exists('project_user', 'user_id')->where('project_id', $project->id)],
            'milestone_id' => ['nullable', Rule::exists('milestones', 'id')->where('project_id', $project->id)],
        ], ['assignee_id.exists' => 'The assignee must be a member of the project.']);
    }
}
