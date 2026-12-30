<?php

namespace App\Services;

use App\Http\Controllers\Office\AttachmentController;
use App\Models\Project;
use App\Models\Task;
use App\Notifications\OfficeNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Everything that has to happen when a task is made, changed or removed. */
class TaskService
{
    /** @param array<string, mixed> $data task columns, and optionally label_ids and blocker_ids */
    public function create(Project $project, array $data, int $creatorId): Task
    {
        $task = DB::transaction(function () use ($project, $data, $creatorId) {
            // The lock keeps task numbers unique when two people press at once.
            $locked = Project::lockForUpdate()->findOrFail($project->id);
            $locked->increment('task_counter');
            $status = $data['status'] ?? 'todo';
            $task = $locked->tasks()->create([
                ...Arr::except($data, ['label_ids', 'blocker_ids']),
                'number' => $locked->task_counter,
                'creator_id' => $creatorId,
                'position' => (int) $locked->tasks()->where('status', $status)->max('position') + 1,
                'completed_at' => $status === 'done' ? now() : null,
            ]);
            $task->setRelation('project', $locked);
            $this->link($task, $data);
            $task->record('created the task');
            $locked->record("created {$this->code($task)} {$task->title}");

            return $task;
        });

        $this->notifyAssignee($task);

        return $task;
    }

    /** @param array<string, mixed> $data */
    public function update(Task $task, array $data): void
    {
        $previous = $task->only('status', 'assignee_id');
        $status = $data['status'] ?? $task->status;

        DB::transaction(function () use ($task, $data, $status, $previous) {
            $this->link($task, $data);

            if ($status === 'done' && $previous['status'] !== 'done') {
                $this->mustBeReady($task);
            }

            $task->update([...Arr::except($data, ['label_ids', 'blocker_ids']), 'completed_at' => $status === 'done' ? ($task->completed_at ?? now()) : null]);

            if ($status !== $previous['status']) {
                $this->moved($task);
            }
        });

        if ($task->assignee_id !== $previous['assignee_id']) {
            $this->notifyAssignee($task);
        }
    }

    public function remove(Task $task): void
    {
        DB::transaction(function () use ($task) {
            $task->project->record("deleted {$this->code($task)} {$task->title}");
            AttachmentController::purge($task);
            $task->activities()->delete();
            $task->delete();
        });
    }

    public function code(Task $task): string
    {
        return "{$task->project->key}-{$task->number}";
    }

    private function link(Task $task, array $data): void
    {
        if (array_key_exists('label_ids', $data)) {
            $task->labels()->sync($data['label_ids'] ?? []);
        }

        if (array_key_exists('blocker_ids', $data)) {
            $ids = array_map('intval', $data['blocker_ids'] ?? []);
            $this->mustNotCircle($task, $ids);
            $task->blockers()->sync($ids);
        }
    }

    /** Follows the chain of blockers: a task may never wait for itself. */
    private function mustNotCircle(Task $task, array $ids): void
    {
        $seen = [];

        while ($ids) {
            if (in_array($task->id, $ids, true)) {
                throw ValidationException::withMessages(['blocker_ids' => 'These tasks would wait for each other.']);
            }

            $seen = [...$seen, ...$ids];
            $ids = DB::table('task_dependencies')->whereIn('task_id', $ids)->whereNotIn('blocker_id', $seen)->pluck('blocker_id')->all();
        }
    }

    private function mustBeReady(Task $task): void
    {
        $open = $task->blockers()->where('status', '!=', 'done')->first();

        if ($open) {
            $open->setRelation('project', $task->project);

            throw ValidationException::withMessages(['status' => "{$this->code($open)} {$open->title} has to be finished first."]);
        }

        if ($task->subtasks()->where('status', '!=', 'done')->exists()) {
            throw ValidationException::withMessages(['status' => 'Finish the subtasks first.']);
        }
    }

    private function moved(Task $task): void
    {
        $label = str_replace('_', ' ', $task->status);
        $task->record("moved the task to {$label}");
        $task->project->record("moved {$this->code($task)} to {$label}");

        if ($task->status !== 'done') {
            return;
        }

        app(TicketService::class)->taskDone($task);
        $task->project->tellChat("✅ {$this->code($task)} {$task->title}\n".url($task->url()));

        $creator = $task->creator()->active()->whereKeyNot(auth()->id() ?? 0)->first();
        $creator?->notify(new OfficeNotification('Task finished', (auth()->user()?->name ?? 'Somebody')." finished {$task->title}.", $task->url()));

        foreach ($task->blocking()->where('status', '!=', 'done')->whereNotNull('assignee_id')->with('assignee')->get() as $next) {
            if ($next->assignee_id !== auth()->id() && ! $next->blockers()->where('status', '!=', 'done')->exists()) {
                $next->assignee->notify(new OfficeNotification('You can start', "{$next->title} no longer waits for another task.", $next->url()));
            }
        }

        if ($task->repeats) {
            $this->repeat($task);
        }
    }

    /** A repeating task makes its next copy when it is finished. The copy repeats from then on. */
    private function repeat(Task $task): void
    {
        $shift = fn ($date) => match ($task->repeats) {
            'daily' => $date?->addDay(), 'weekly' => $date?->addWeek(), default => $date?->addMonthNoOverflow(),
        };
        $next = $this->create($task->project, [
            ...$task->only('title', 'description', 'kind', 'priority', 'assignee_id', 'milestone_id', 'estimate_minutes', 'repeats'),
            'starts_on' => $shift($task->starts_on?->copy()), 'due_on' => $shift($task->due_on?->copy() ?? today()),
            'label_ids' => $task->labels()->pluck('labels.id')->all(),
        ], $task->creator_id ?? auth()->id());
        $next->checklist()->createMany($task->checklist()->get(['title'])->toArray());
        $task->update(['repeats' => null]);
    }

    private function notifyAssignee(Task $task): void
    {
        if ($task->assignee_id && $task->assignee_id !== auth()->id()) {
            $task->load('assignee')->assignee->notify(new OfficeNotification('Task assigned to you', $task->title, $task->url(), mail: true));
        }
    }
}
