<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Label;
use App\Models\Project;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Milestones, sprints, labels, risks, status reports and files of a project. */
class ProjectPlanController extends Controller
{
    public function storeMilestone(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);
        $milestone = $project->milestones()->create($this->milestoneData($request));
        $project->record("added milestone {$milestone->name}");

        return $this->done('Milestone added.');
    }

    public function updateMilestone(Request $request, Project $project, int $milestone): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->milestones()->findOrFail($milestone)->update($this->milestoneData($request));

        return $this->done('Milestone updated.');
    }

    public function toggleMilestone(Project $project, int $milestone): RedirectResponse
    {
        $this->authorize('manage', $project);
        $milestone = $project->milestones()->findOrFail($milestone);
        $milestone->update(['completed_at' => $milestone->completed_at ? null : now()]);
        $project->record(($milestone->completed_at ? 'completed' : 'reopened')." milestone {$milestone->name}");

        if ($milestone->completed_at) {
            $project->tellChat("🎉 Milestone reached: {$milestone->name}");
        }

        return $this->done('Milestone updated.');
    }

    public function destroyMilestone(Project $project, int $milestone): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->milestones()->findOrFail($milestone)->delete();

        return $this->done('Milestone removed.');
    }

    public function storeSprint(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->sprints()->create($this->sprintData($request));

        return $this->done('Sprint planned.');
    }

    public function updateSprint(Request $request, Project $project, int $sprint): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->sprints()->where('status', '!=', 'closed')->findOrFail($sprint)->update($this->sprintData($request));

        return $this->done('Sprint updated.');
    }

    public function startSprint(Project $project, int $sprint): RedirectResponse
    {
        $this->authorize('manage', $project);

        if ($project->sprints()->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['sprint' => 'Close the running sprint first.']);
        }

        $sprint = $project->sprints()->where('status', 'planned')->findOrFail($sprint);
        $sprint->update(['status' => 'active']);
        $project->record("started {$sprint->name}");
        $project->tellChat("🚀 {$sprint->name} started. ".($sprint->goal ? "Goal: {$sprint->goal}" : ''));

        return $this->done('Sprint started.');
    }

    /** Finished tasks stay with the sprint. The others go to the next one, or back to the backlog. */
    public function closeSprint(Request $request, Project $project, int $sprint): RedirectResponse
    {
        $this->authorize('manage', $project);
        $next = $request->validate(['next_id' => ['nullable', Rule::exists('sprints', 'id')->where('project_id', $project->id)->where('status', 'planned')]])['next_id'] ?? null;
        $sprint = $project->sprints()->where('status', 'active')->findOrFail($sprint);

        DB::transaction(function () use ($sprint, $project, $next) {
            $total = $sprint->tasks()->count();
            $done = $sprint->tasks()->where('status', 'done')->count();
            $sprint->tasks()->where('status', '!=', 'done')->update(['sprint_id' => $next]);
            $sprint->update(['status' => 'closed', 'closed_at' => now(), 'total_count' => $total, 'done_count' => $done]);
            $project->record("closed {$sprint->name}: {$done} of {$total} tasks done");
            $project->tellChat("🏁 {$sprint->name} closed: {$done} of {$total} tasks done.");
        });

        return $this->done('Sprint closed.');
    }

    public function destroySprint(Project $project, int $sprint): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->sprints()->where('status', 'planned')->findOrFail($sprint)->delete();

        return $this->done('Sprint removed. Its tasks are in the backlog.');
    }

    public function storeLabel(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $project->labels()->create($this->labelData($request, $project));

        return $this->done('Label added.');
    }

    public function updateLabel(Request $request, Project $project, int $label): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $project->labels()->findOrFail($label)->update($this->labelData($request, $project, $label));

        return $this->done('Label updated.');
    }

    public function destroyLabel(Project $project, int $label): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->labels()->findOrFail($label)->delete();

        return $this->done('Label removed.');
    }

    public function storeRisk(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $risk = $project->risks()->create($this->riskData($request, $project));
        $project->record("added risk {$risk->title}");

        return $this->done('Risk added.');
    }

    public function updateRisk(Request $request, Project $project, int $risk): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $project->risks()->findOrFail($risk)->update($this->riskData($request, $project));

        return $this->done('Risk updated.');
    }

    public function destroyRisk(Project $project, int $risk): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->risks()->findOrFail($risk)->delete();

        return $this->done('Risk removed.');
    }

    /** A status report. Members and the channel get it, and the project shows its health. */
    public function storeUpdate(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('manage', $project);
        $data = $request->validate(['health' => ['required', Rule::in(Project::HEALTH)], 'body' => ['required', 'string', 'max:5000']]);

        DB::transaction(function () use ($project, $data, $request) {
            $project->updates()->create([...$data, 'user_id' => $request->user()->id]);
            $project->update(['health' => $data['health']]);
            $label = str_replace('_', ' ', $data['health']);
            $project->record("reported the project as {$label}");
            $project->tellChat("📣 Status: {$label}\n{$data['body']}");
        });

        Notification::send($project->members()->whereNull('deactivated_at')->whereKeyNot($request->user()->id)->get(),
            new OfficeNotification("{$project->name}: ".str_replace('_', ' ', $data['health']), mb_strimwidth($data['body'], 0, 140, '…'), "/office/projects/{$project->id}"));

        return $this->done('Status report sent.');
    }

    public function destroyUpdate(Project $project, int $update): RedirectResponse
    {
        $this->authorize('manage', $project);
        $project->updates()->findOrFail($update)->delete();
        $project->update(['health' => $project->updates()->latest('id')->value('health')]);

        return $this->done('Status report removed.');
    }

    public function attach(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]]);
        $file = $project->attach($request->file('file'), $request->user()->id);
        $project->record("added file {$file->name}");

        return $this->done('File uploaded.');
    }

    public function detach(Request $request, Project $project, int $file): RedirectResponse
    {
        $this->authorize('contribute', $project);
        $file = $project->attachments()->findOrFail($file);
        abort_unless($file->user_id === $request->user()->id || $request->user()->can('manage', $project), 403);
        $project->record("removed file {$file->name}");
        AttachmentController::remove($file);

        return $this->done('File removed.');
    }

    private function milestoneData(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:255'], 'due_on' => ['nullable', 'date'], 'description' => ['nullable', 'string', 'max:1000']]);
    }

    private function sprintData(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:255'], 'goal' => ['nullable', 'string', 'max:1000'], 'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after:starts_on']]);
    }

    private function labelData(Request $request, Project $project, ?int $label = null): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:40', Rule::unique('labels')->where('project_id', $project->id)->ignore($label)], 'color' => ['required', Rule::in(Label::COLORS)]]);
    }

    private function riskData(Request $request, Project $project): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'], 'response' => ['nullable', 'string', 'max:1000'], 'likelihood' => ['required', 'integer', 'between:1,3'], 'impact' => ['required', 'integer', 'between:1,3'],
            'owner_id' => ['nullable', Rule::exists('project_user', 'user_id')->where('project_id', $project->id)], 'status' => ['required', Rule::in(['open', 'closed'])],
        ]);
    }
}
