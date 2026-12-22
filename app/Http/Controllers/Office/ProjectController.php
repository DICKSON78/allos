<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('office/projects/index', [
            'projects' => Project::visibleTo($request->user())
                ->with('client:id,name', 'owner:id,name')
                ->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done'), 'members'])
                ->orderByRaw("FIELD(status, 'active', 'planning', 'on_hold', 'completed', 'archived')")
                ->orderBy('name')->get(),
            'users' => User::options(),
            'clients' => $this->clients($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $project = DB::transaction(function () use ($data, $request) {
            $members = $data['member_ids'] ?? [];
            unset($data['member_ids']);
            $project = Project::create([...$data, 'key' => strtoupper($data['key']), 'owner_id' => $request->user()->id]);
            $channel = Channel::create([
                'name' => 'proj-'.strtolower($project->key), 'topic' => $project->name, 'type' => 'private',
                'project_id' => $project->id, 'created_by' => $request->user()->id,
            ]);
            $project->setRelation('channel', $channel);
            $this->syncMembers($project, $members);
            $project->record('created the project');

            return $project;
        });

        return $this->done('Project created.', "/office/projects/{$project->id}");
    }

    public function show(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);

        return Inertia::render('office/projects/show', [
            'project' => $project->load('client:id,name', 'owner:id,name', 'members:id,name,job_title', 'channel:id,project_id,name'),
            'tasks' => $project->tasks()->with('assignee:id,name', 'milestone:id,name')
                ->withCount(['comments', 'checklist', 'checklist as checklist_done_count' => fn ($q) => $q->where('done', true)])
                ->orderBy('position')->orderBy('id')->get(),
            'milestones' => $project->milestones()->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])->orderBy('due_on')->get(),
            'activities' => $project->activities()->with('user:id,name')->latest('id')->limit(50)->get(),
            'minutes' => (int) DB::table('time_logs')->join('tasks', 'tasks.id', '=', 'time_logs.task_id')->where('tasks.project_id', $project->id)->sum('minutes'),
            'users' => User::options(),
            'clients' => $this->clients($request),
            'canManage' => $request->user()->can('manage', $project),
            'canContribute' => $request->user()->can('contribute', $project),
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);
        $data = $this->validated($request, $project);

        DB::transaction(function () use ($data, $project) {
            $members = $data['member_ids'] ?? [];
            unset($data['member_ids']);
            $project->update([...$data, 'key' => strtoupper($data['key'])]);
            $project->channel()->update(['name' => 'proj-'.strtolower($project->key), 'archived_at' => $project->status === 'archived' ? now() : null]);
            $this->syncMembers($project->load('channel'), $members);
            $project->record('updated the project');
        });

        return $this->done('Project updated.');
    }

    public function storeMilestone(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);
        $milestone = $project->milestones()->create($request->validate(['name' => ['required', 'string', 'max:255'], 'due_on' => ['nullable', 'date']]));
        $project->record("added milestone {$milestone->name}");

        return $this->done('Milestone added.');
    }

    public function toggleMilestone(Project $project, int $milestone): RedirectResponse
    {
        $this->authorize('manage', $project);
        $milestone = $project->milestones()->findOrFail($milestone);
        $milestone->update(['completed_at' => $milestone->completed_at ? null : now()]);
        $project->record(($milestone->completed_at ? 'completed' : 'reopened')." milestone {$milestone->name}");

        return $this->done('Milestone updated.');
    }

    public function destroyMilestone(Project $project, int $milestone): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->milestones()->findOrFail($milestone)->delete();

        return $this->done('Milestone removed.');
    }

    /** The project and its chat channel always have the same members. */
    private function syncMembers(Project $project, array $ids): void
    {
        $ids = array_values(array_unique([...array_map('intval', $ids), $project->owner_id]));
        $changes = $project->members()->sync($ids);
        $project->channel->members()->sync($ids);

        // People who left the project cannot keep its open tasks.
        $project->tasks()->whereIn('assignee_id', $changes['detached'])->where('status', '!=', 'done')->update(['assignee_id' => null]);

        Notification::send(
            User::whereIn('id', $changes['attached'])->whereKeyNot(auth()->id())->get(),
            new OfficeNotification('Added to a project', "You are now a member of {$project->name}.", "/office/projects/{$project->id}", mail: true),
        );
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'key' => ['required', 'string', 'alpha_num:ascii', 'max:8', Rule::unique('projects')->ignore($project)],
            'description' => ['nullable', 'string', 'max:5000'],
            'client_id' => ['nullable', 'exists:clients,id'],
            'status' => ['required', Rule::in(Project::STATUSES)],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'member_ids' => ['array'],
            'member_ids.*' => [$this->activeUser()],
        ]);
    }

    private function clients(Request $request): mixed
    {
        return Client::orderBy('name')->get(['id', 'name']);
    }
}
