<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Channel;
use App\Models\Client;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Task;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        $projects = Project::visibleTo($request->user())
            ->with('client:id,name', 'owner:id,name')
            ->withPace()->withCount('members')
            ->orderByRaw("FIELD(status, 'active', 'planning', 'on_hold', 'completed', 'archived')")
            ->orderBy('name')->get()->makeHidden(['budget', 'hour_cost'])->map(fn ($p) => [...$p->toArray(), 'pace' => $p->pace()]);

        return Inertia::render('office/projects/index', [
            'projects' => $projects,
            'users' => User::options(),
            'clients' => Client::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $source = isset($data['copy_from']) ? Project::findOrFail($data['copy_from']) : null;

        if ($source) {
            $this->authorize('view', $source);
        }

        $project = DB::transaction(function () use ($data, $request, $source) {
            $project = Project::create([...Arr::except($data, ['member_ids', 'copy_from', 'quotation_id']), 'owner_id' => $data['owner_id'] ?? $request->user()->id]);
            $channel = Channel::create([
                'name' => 'proj-'.strtolower($project->key), 'topic' => $project->name, 'type' => 'private',
                'project_id' => $project->id, 'created_by' => $request->user()->id,
            ]);
            $project->setRelation('channel', $channel);
            $this->syncMembers($project, $data['member_ids'] ?? []);
            $project->record('created the project');

            // Started from an accepted quotation of the same client.
            if (isset($data['quotation_id']) && $request->user()->can('crm.manage')) {
                Quotation::whereKey($data['quotation_id'])->where('status', 'accepted')->where('client_id', $project->client_id)->whereNull('project_id')->update(['project_id' => $project->id]);
            }

            if ($source) {
                $this->copyPlan($source, $project, $request->user()->id);
            }

            return $project;
        });

        return $this->done('Project created.', "/office/projects/{$project->id}");
    }

    public function show(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);
        $manage = $request->user()->can('manage', $project);

        if (! $manage) {
            $project->makeHidden(['budget', 'hour_cost']);
        }

        return Inertia::render('office/projects/show', [
            'project' => $project->load('client:id,name', 'owner:id,name', 'members:id,name,job_title', 'channel:id,project_id,name'),
            'pace' => Project::withPace()->findOrFail($project->id)->pace(),
            'tasks' => $project->tasks()->with('assignee:id,name', 'milestone:id,name', 'parent:id,number,title', 'labels:id,name,color', 'blockers:id,number,title,status')
                ->withCount(['comments', 'checklist', 'checklist as checklist_done_count' => fn ($q) => $q->where('done', true)])
                ->withSum('timeLogs as logged_minutes', 'minutes')
                ->orderBy('position')->orderBy('id')->get()->makeHidden('description'),
            'milestones' => $project->milestones()->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])->orderByRaw('due_on IS NULL')->orderBy('due_on')->get(),
            'sprints' => $project->sprints()->orderByRaw("FIELD(status, 'active', 'planned', 'closed')")->orderBy('starts_on')->get(),
            'labels' => $project->labels()->withCount('tasks')->orderBy('name')->get(),
            'risks' => $project->risks()->with('owner:id,name')->orderByRaw("status = 'closed'")->orderByRaw('likelihood * impact DESC')->get(),
            'updates' => $project->updates()->with('user:id,name')->latest('id')->limit(30)->get(),
            'files' => Attachment::with('user:id,name')->where(fn ($q) => $q->where(fn ($p) => $p->where('attachable_type', $project->getMorphClass())->where('attachable_id', $project->id))
                ->orWhere(fn ($p) => $p->where('attachable_type', (new Task)->getMorphClass())->whereIn('attachable_id', $project->tasks()->select('id'))))->latest('id')->get(),
            'activities' => $project->activities()->with('user:id,name')->latest('id')->limit(50)->get(),
            'minutes' => (int) $project->timeLogs()->sum('minutes'),
            'money' => $manage ? $this->figures($project) : null,
            'users' => User::options(),
            'clients' => Client::orderBy('name')->get(['id', 'name']),
            'canManage' => $manage,
            'canContribute' => $request->user()->can('contribute', $project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);
        $data = $this->validated($request, $project);

        DB::transaction(function () use ($data, $project) {
            $project->update(Arr::except(isset($data['owner_id']) ? $data : Arr::except($data, 'owner_id'), ['member_ids', 'copy_from', 'quotation_id']));
            $project->channel()->update(['name' => 'proj-'.strtolower($project->key), 'archived_at' => $project->status === 'archived' ? now() : null]);
            $this->syncMembers($project->load('channel'), $data['member_ids'] ?? []);
            $project->record('updated the project');
        });

        return $this->done('Project updated.');
    }

    /** Projects with money or working time in them are part of the books, so those are archived instead. */
    public function destroy(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);
        $request->validate(['key' => ['required', 'string', Rule::in([$project->key, strtolower($project->key)])]], ['key.in' => "Write {$project->key} to delete this project."]);

        if ($project->invoices()->exists() || $project->expenses()->exists() || $project->purchases()->exists() || $project->orders()->exists() || $project->bills()->exists() || $project->timeLogs()->exists()) {
            throw ValidationException::withMessages(['key' => 'This project has logged time, expenses, purchases, bills or invoices. Archive it instead, so the reports stay correct.']);
        }

        DB::transaction(function () use ($project) {
            foreach ($project->tasks()->get() as $task) {
                AttachmentController::purge($task);
                $task->activities()->delete();
            }

            foreach ($project->channel?->messages()->withTrashed()->whereHas('attachments')->get() ?? [] as $message) {
                AttachmentController::purge($message);
            }

            AttachmentController::purge($project);
            $project->activities()->delete();
            $project->delete();
        });

        return $this->done('Project deleted.', '/office/projects');
    }

    public function setRole(Request $request, Project $project, User $user): RedirectResponse
    {
        $this->authorize('manage', $project);
        $role = $request->validate(['role' => ['required', Rule::in(Project::ROLES)]])['role'];
        abort_if($user->id === $project->owner_id, 422, 'The owner always leads the project.');
        abort_unless($project->members()->updateExistingPivot($user->id, ['role' => $role]), 404);
        $project->record("made {$user->name} a {$role}");

        return $this->done('Role changed.');
    }

    public function export(Project $project): StreamedResponse
    {
        $this->authorize('view', $project);

        return Csv::download(strtolower($project->key).'-tasks-'.today()->toDateString(), ['Number', 'Title', 'Type', 'Status', 'Priority', 'Assignee', 'Milestone', 'Sprint', 'Labels', 'Part of', 'Waits for', 'Start', 'Due', 'Finished', 'Estimate (h)', 'Logged (h)'],
            $project->tasks()->with('assignee', 'milestone', 'sprint', 'labels', 'parent', 'blockers')->withSum('timeLogs as logged_minutes', 'minutes')->orderBy('number')->get()->map(fn (Task $t) => [
                "{$project->key}-{$t->number}", $t->title, $t->kind, $t->status, $t->priority, $t->assignee?->name, $t->milestone?->name, $t->sprint?->name, $t->labels->pluck('name')->join(', '),
                $t->parent ? "{$project->key}-{$t->parent->number}" : null, $t->blockers->map(fn ($b) => "{$project->key}-{$b->number}")->join(', '),
                $t->starts_on?->toDateString(), $t->due_on?->toDateString(), $t->completed_at?->toDateString(), round($t->estimate_minutes / 60, 2), round($t->logged_minutes / 60, 2)]));
    }

    /** What was planned, spent and earned. Only for those who manage the project. */
    private function figures(Project $project): array
    {
        $minutes = (int) $project->timeLogs()->sum('minutes');
        $sum = fn ($query, string $column) => $query->selectRaw("currency, sum({$column}) as total")->groupBy('currency')->pluck('total', 'currency')->map(fn ($v) => (int) $v);

        $orders = $sum($project->orders()->whereIn('status', PurchaseOrder::BOUND), 'committed');

        return [
            'labour' => intdiv($minutes * $project->hour_cost, 60),
            'expenses' => $sum($project->expenses()->whereIn('status', ['approved', 'paid']), 'amount'),
            // An order takes the place of the part of the request that it covers.
            'purchases' => $orders->mergeRecursive($sum($project->purchases()->whereIn('status', PurchaseRequest::BOUND), 'committed'))->map(fn ($v) => array_sum((array) $v)),
            // A bill for a purchase would count the same money twice.
            'bills' => $sum($project->bills()->where('status', 'approved')->whereNull('purchase_request_id')->whereNull('purchase_order_id'), 'total'),
            'invoiced' => $sum($project->invoices()->where('status', 'sent'), 'total'),
            'credited' => $project->invoices()->join('credit_notes', 'credit_notes.invoice_id', '=', 'invoices.id')->whereNull('cancelled_at')->selectRaw('currency, sum(credit_notes.total) as total')->groupBy('currency')->pluck('total', 'currency')->map(fn ($v) => (int) $v),
            'received' => $project->invoices()->join('payments', 'payments.invoice_id', '=', 'invoices.id')->selectRaw('currency, sum(payments.amount) as total')->groupBy('currency')->pluck('total', 'currency')->map(fn ($v) => (int) $v),
        ];
    }

    /** Copies labels, milestones, tasks and checklists. Dates move along with the start of the new project. */
    private function copyPlan(Project $from, Project $to, int $by): void
    {
        $days = (int) ($from->starts_on ?? $from->created_at->startOfDay())->diffInDays($to->starts_on ?? today());
        $move = fn ($date) => $date?->copy()->addDays($days);
        $labels = $milestones = $tasks = [];

        foreach ($from->labels as $label) {
            $labels[$label->id] = $to->labels()->create($label->only('name', 'color'))->id;
        }

        foreach ($from->milestones as $m) {
            $milestones[$m->id] = $to->milestones()->create([...$m->only('name', 'description'), 'due_on' => $move($m->due_on)])->id;
        }

        $all = $from->tasks()->with('labels', 'checklist', 'blockers')->orderBy('number')->get();

        foreach ($all as $i => $t) {
            $copy = $to->tasks()->create([
                ...$t->only('title', 'description', 'kind', 'priority', 'estimate_minutes', 'repeats'), 'number' => $i + 1, 'position' => $i, 'creator_id' => $by,
                'milestone_id' => $milestones[$t->milestone_id] ?? null, 'starts_on' => $move($t->starts_on), 'due_on' => $move($t->due_on),
            ]);
            $copy->labels()->sync($t->labels->map(fn ($l) => $labels[$l->id]));
            $copy->checklist()->createMany($t->checklist->map->only('title'));
            $tasks[$t->id] = $copy;
        }

        foreach ($all as $t) {
            $tasks[$t->id]->update(['parent_id' => isset($tasks[$t->parent_id]) ? $tasks[$t->parent_id]->id : null]);
            $tasks[$t->id]->blockers()->sync($t->blockers->map(fn ($b) => $tasks[$b->id]->id));
        }

        $to->update(['task_counter' => $all->count()]);
        $to->record("copied the plan of {$from->name}");
    }

    /** The project and its chat channel always have the same members. */
    private function syncMembers(Project $project, array $ids): void
    {
        $ids = array_values(array_unique([...array_map('intval', $ids), (int) $project->owner_id]));
        $changes = $project->members()->sync($ids);
        $project->members()->updateExistingPivot($project->owner_id, ['role' => 'lead']);
        $project->channel->members()->sync($ids);

        // People who left the project cannot keep its open tasks.
        $project->tasks()->whereIn('assignee_id', $changes['detached'])->where('status', '!=', 'done')->update(['assignee_id' => null]);
        DB::table('task_watchers')->whereIn('user_id', $changes['detached'])->whereIn('task_id', $project->tasks()->select('id'))->delete();
        DB::table('task_timers')->whereIn('user_id', $changes['detached'])->whereIn('task_id', $project->tasks()->select('id'))->delete();

        Notification::send(
            User::whereIn('id', $changes['attached'])->whereKeyNot(auth()->id())->get(),
            new OfficeNotification('Added to a project', "You are now a member of {$project->name}.", "/office/projects/{$project->id}", mail: true),
        );
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'key' => ['required', 'string', 'alpha_num:ascii', 'max:8', Rule::unique('projects')->ignore($project)],
            'description' => ['nullable', 'string', 'max:5000'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'owner_id' => ['nullable', $this->activeUser()],
            'status' => ['required', Rule::in(Project::STATUSES)],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'budget' => ['sometimes', 'nullable'],
            'hour_cost' => ['sometimes', 'nullable'],
            'is_template' => ['sometimes', 'boolean'],
            'notify_chat' => ['sometimes', 'boolean'],
            'copy_from' => ['nullable', 'integer', 'exists:projects,id'],
            'quotation_id' => ['nullable', 'integer'],
            'member_ids' => ['array'],
            'member_ids.*' => [$this->activeUser()],
        ]);

        foreach (['budget', 'hour_cost'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->money($data[$field] ?: 0, 'TZS', $field, true);
            }
        }

        return [...$data, 'key' => strtoupper($data['key'])];
    }
}
