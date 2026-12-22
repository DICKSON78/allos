<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskTimer;
use App\Models\TimeLog;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\TaskService;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Working time on tasks: logging it, the running clock, and who has how much to do. */
class TimeController extends Controller
{
    public function index(Request $request): Response
    {
        [$month, $filter, $query] = $this->logs($request);
        $sum = fn (string $by) => (clone $query)->join('tasks as t', 't.id', '=', 'time_logs.task_id')->selectRaw("{$by} as id, sum(minutes) as minutes")->groupBy($by)->pluck('minutes', 'id');
        $people = $sum('time_logs.user_id');
        $projects = $sum('t.project_id');
        $names = fn (string $model, $rows) => $model::whereKey($rows->keys())->get(['id', 'name'])->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'minutes' => (int) $rows[$m->id]])->sortByDesc('minutes')->values();

        return Inertia::render('office/projects/time', [
            'month' => $month->format('Y-m'), 'filter' => $filter,
            'logs' => (clone $query)->with('user:id,name', 'task:id,project_id,number,title', 'task.project:id,key,name')->latest('worked_on')->latest('id')->paginate(50)->withQueryString(),
            'people' => $names(User::class, $people), 'projects' => $names(Project::class, $projects),
            'myTasks' => Task::with('project:id,key')->where('assignee_id', $request->user()->id)->where('status', '!=', 'done')->whereHas('project', fn ($q) => $q->where('status', '!=', 'archived'))->orderBy('title')->get(['id', 'project_id', 'number', 'title'])
                ->map(fn ($t) => ['id' => $t->id, 'name' => "{$t->project->key}-{$t->number} {$t->title}"]),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$month, , $query] = $this->logs($request);

        return Csv::download('time-'.$month->format('Y-m'), ['Date', 'Employee', 'Project', 'Task', 'Hours', 'Note'],
            $query->with('user:id,name', 'task.project:id,key,name')->orderBy('worked_on')->get()->map(fn (TimeLog $l) => [
                $l->worked_on->toDateString(), $l->user->name, $l->task->project->name, "{$l->task->project->key}-{$l->task->number} {$l->task->title}", round($l->minutes / 60, 2), $l->note]));
    }

    public function store(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);
        $task->timeLogs()->create([...$this->validated($request), 'user_id' => $request->user()->id]);

        return $this->done('Time logged.');
    }

    public function update(Request $request, Task $task, int $log): RedirectResponse
    {
        $this->log($request, $task, $log)->update($this->validated($request));

        return $this->done('Time updated.');
    }

    public function destroy(Request $request, Task $task, int $log): RedirectResponse
    {
        $this->log($request, $task, $log)->delete();

        return $this->done('Time removed.');
    }

    /** Starting a clock stops the one that was running, so no hour counts twice. */
    public function start(Request $request, Task $task): RedirectResponse
    {
        $this->authorize('contribute', $task->project);

        DB::transaction(function () use ($request, $task) {
            User::lockForUpdate()->find($request->user()->id);
            TaskTimer::find($request->user()->id)?->stop();
            TaskTimer::create(['user_id' => $request->user()->id, 'task_id' => $task->id, 'started_at' => now()]);

            if ($task->status === 'todo') {
                app(TaskService::class)->update($task, ['status' => 'in_progress']);
            }
        });

        return $this->done('The clock is running.');
    }

    public function stop(Request $request): RedirectResponse
    {
        $log = DB::transaction(fn () => TaskTimer::lockForUpdate()->find($request->user()->id)?->stop());

        return $log ? $this->done(sprintf('Logged %d h %02d min. You can still change it on the task.', intdiv($log->minutes, 60), $log->minutes % 60)) : back();
    }

    /** Open work of everybody against the hours they have in the next two weeks. */
    public function workload(AttendanceService $attendance): Response
    {
        $from = CarbonImmutable::today();
        $to = $from->addDays(13);
        $users = User::active()->orderBy('name')->get();
        $hours = $attendance->available($users, $from, $to);
        $tasks = Task::with('project:id,key,name')->withSum('timeLogs as logged_minutes', 'minutes')->whereNotNull('assignee_id')->where('status', '!=', 'done')
            ->whereHas('project', fn ($q) => $q->whereIn('status', ['planning', 'active'])->where('is_template', false))->orderByRaw('due_on IS NULL')->orderBy('due_on')->get()->groupBy('assignee_id');
        $logged = TimeLog::whereDate('worked_on', '>', $from->subDays(7))->selectRaw('user_id, sum(minutes) as total')->groupBy('user_id')->pluck('total', 'user_id');

        return Inertia::render('office/projects/workload', [
            'until' => $to->toDateString(),
            'people' => $users->map(function (User $u) use ($tasks, $hours, $logged, $from, $to) {
                $open = $tasks->get($u->id, collect());
                $left = fn (Task $t) => max(0, $t->estimate_minutes - (int) $t->logged_minutes);

                return [
                    ...$u->only('id', 'name', 'job_title'), 'capacity' => $hours[$u->id], 'logged' => (int) ($logged[$u->id] ?? 0),
                    'planned' => $open->filter(fn ($t) => ! $t->due_on || $t->due_on <= $to)->sum($left),
                    'late' => $open->filter(fn ($t) => $t->due_on && $t->due_on < $from)->count(), 'unestimated' => $open->where('estimate_minutes', 0)->count(),
                    'tasks' => $open->map(fn ($t) => [...$t->only('id', 'number', 'title', 'status', 'priority', 'due_on'), 'code' => "{$t->project->key}-{$t->number}", 'left' => $left($t)])->values(),
                ];
            })->sortByDesc(fn ($p) => $p['capacity'] ? $p['planned'] / $p['capacity'] : $p['planned'])->values(),
        ]);
    }

    /** @return array{CarbonImmutable, array<string, mixed>, Builder<TimeLog>} */
    private function logs(Request $request): array
    {
        $filter = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'user' => ['nullable', 'integer'], 'project' => ['nullable', 'integer']]);
        $month = CarbonImmutable::parse(($filter['month'] ?? now()->format('Y-m')).'-01');
        $me = $request->user();
        $query = TimeLog::query()->whereBetween('worked_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            // Everybody sees their own time, and project leads that of their projects.
            ->when(! $me->can('projects.view-all'), fn ($q) => $q->where(fn ($w) => $w->where('time_logs.user_id', $me->id)
                ->orWhereHas('task.project', fn ($p) => $p->whereHas('members', fn ($m) => $m->whereKey($me->id)->where('project_user.role', 'lead')))))
            ->when($filter['user'] ?? null, fn ($q, $id) => $q->where('time_logs.user_id', $id))
            ->when($filter['project'] ?? null, fn ($q, $id) => $q->whereHas('task', fn ($t) => $t->where('project_id', $id)));

        return [$month, $filter, $query];
    }

    private function log(Request $request, Task $task, int $id): TimeLog
    {
        $this->authorize('contribute', $task->project);
        $log = $task->timeLogs()->findOrFail($id);
        abort_unless($log->user_id === $request->user()->id || $request->user()->can('manage', $task->project), 403);

        return $log;
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'hours' => ['required', 'numeric', 'min:0.01', 'max:24'],
            'worked_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return ['minutes' => max(1, (int) round($data['hours'] * 60)), 'worked_on' => $data['worked_on'], 'note' => $data['note'] ?? null];
    }
}
