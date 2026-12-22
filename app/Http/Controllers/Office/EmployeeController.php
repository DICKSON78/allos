<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\AssetAssignment;
use App\Models\EmployeeFile;
use App\Models\EmployeeProfile;
use App\Models\EmployeeStep;
use App\Models\PerformanceReview;
use App\Models\Task;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Rules\SignatureRule;
use App\Services\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The file of one employee. HR sees it all, the person their own part, and the manager the reviews. */
class EmployeeController extends Controller
{
    public function show(Request $request, User $user, LeaveService $leave): Response
    {
        $me = $request->user();
        $user->load('department:id,name', 'employeeProfile.manager:id,name', 'payProfile');
        [$self, $hr, $manager] = [$me->is($user), $me->can('people.manage'), $this->manages($me, $user)];
        abort_unless($self || $hr || $manager, 403);
        $profile = $user->employeeProfile;
        $private = $self || $hr;

        return Inertia::render('office/employee', [
            'employee' => [...$user->only('id', 'name', 'email', 'phone', 'job_title', 'department'), 'started_on' => $user->started_on?->toDateString(), 'active' => $user->deactivated_at === null],
            'profile' => [
                'staff_number' => $profile?->staff_number, 'manager_id' => $profile?->manager_id, 'manager' => $profile?->manager,
                ...($private ? ['born_on' => $profile?->born_on?->toDateString(), 'gender' => $profile?->gender, ...array_fill_keys(EmployeeProfile::DETAILS, null), ...($profile->details ?? [])] : []),
            ],
            'contract' => $private && $user->payProfile ? ['type' => $user->payProfile->contract_type, 'starts_on' => $user->payProfile->contract_starts_on?->toDateString(), 'ends_on' => $user->payProfile->contract_ends_on?->toDateString()] : null,
            'files' => $private ? EmployeeFile::with('attachments', 'signatures', 'adder:id,name')->where('user_id', $user->id)->when($self, fn ($q) => $q->where('visible', true))->latest('id')->get() : [],
            // A draft is a note of whoever writes it, so the employee does not see it yet.
            'reviews' => PerformanceReview::with('reviewer:id,name', 'signatures')->where('user_id', $user->id)->when($self, fn ($q) => $q->where('status', '!=', 'draft'))->latest('id')->get(),
            'steps' => $hr ? EmployeeStep::with('doer:id,name')->where('user_id', $user->id)->orderBy('id')->get() : [],
            'open' => $hr ? [
                'equipment' => AssetAssignment::where('user_id', $user->id)->whereNull('returned_at')->count(), 'loans' => $user->loans()->whereIn('status', ['active', 'approved'])->count(),
                'tasks' => Task::where('assignee_id', $user->id)->where('status', '!=', 'done')->count(),
            ] : null,
            'equipment' => $private ? AssetAssignment::with('asset:id,tag,name')->where('user_id', $user->id)->whereNull('returned_at')->get() : [],
            'leave' => $private || $manager ? $leave->balances($user, now()->year) : [],
            'projects' => $user->projects()->visibleTo($me)->whereNotIn('projects.status', ['archived', 'completed'])->orderBy('name')->get(['projects.id', 'name', 'projects.status']),
            'kinds' => EmployeeFile::KINDS, 'users' => $hr ? User::options() : [],
            'isSelf' => $self, 'isHr' => $hr, 'canReview' => ! $self && ($hr || $manager),
        ]);
    }

    /** People keep their own address and emergency contact up to date. */
    public function updateContact(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->is($user) || $request->user()->can('people.manage'), 403);
        $data = $request->validate(['phone' => ['nullable', 'string', 'max:40'], ...array_fill_keys(EmployeeProfile::DETAILS, ['nullable', 'string', 'max:255'])]);
        $user->update(['phone' => $data['phone'] ?? null]);
        unset($data['phone']);
        EmployeeProfile::updateOrCreate(['user_id' => $user->id], ['details' => $data]);

        return $this->done('Contact details saved.');
    }

    public function updateProfile(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'staff_number' => ['nullable', 'string', 'max:40', Rule::unique('employee_profiles')->ignore($user->id, 'user_id')], 'manager_id' => ['nullable', $this->activeUser(), Rule::notIn([$user->id])],
            'born_on' => ['nullable', 'date', 'before:today'], 'gender' => ['nullable', Rule::in(['female', 'male'])],
        ], ['manager_id.not_in' => 'Nobody is their own manager.']);

        // Whoever manages somebody reads their reviews, so HR cannot name their own manager.
        abort_if($request->user()->is($user) && ($data['manager_id'] ?? null) != $user->employeeProfile?->manager_id, 403, 'Somebody else has to choose your manager.');
        EmployeeProfile::updateOrCreate(['user_id' => $user->id], $data);

        return $this->done('Employee file saved.');
    }

    public function storeFile(Request $request, User $user): RedirectResponse
    {
        $this->notOwn($request, $user);
        $data = $request->validate([
            'kind' => ['required', Rule::in(EmployeeFile::KINDS)], 'name' => ['required', 'string', 'max:255'], 'expires_on' => ['nullable', 'date'],
            'visible' => ['boolean'], 'needs_signature' => ['boolean'], 'file' => ['required', 'file', 'max:'.config('office.max_upload_kb')],
        ]);
        unset($data['file']);
        $data['visible'] = ($data['visible'] ?? false) || ($data['needs_signature'] ?? false);
        $file = EmployeeFile::create([...$data, 'user_id' => $user->id, 'added_by' => $request->user()->id]);
        $file->attach($request->file('file'), $request->user()->id);

        if ($file->visible) {
            $user->notify(new OfficeNotification($file->needs_signature ? 'Please sign a document' : 'New document in your file', $file->name, "/office/people/{$user->id}", mail: true));
        }

        return $this->done('File added.');
    }

    public function signFile(Request $request, User $user, int $file): RedirectResponse
    {
        abort_unless($request->user()->is($user), 403);
        $request->validate(['signature' => ['required', new SignatureRule]]);

        DB::transaction(function () use ($request, $user, $file) {
            $file = EmployeeFile::where('user_id', $user->id)->where('visible', true)->where('needs_signature', true)->lockForUpdate()->findOrFail($file);
            abort_if($file->signatures()->exists(), 422, 'This document is already signed.');
            $file->sign($request, 'employee', Storage::disk('local')->get($file->attachments()->firstOrFail()->path));
        });
        Notification::send(User::active()->permission('people.manage')->whereKeyNot($user->id)->get(), new OfficeNotification("{$user->name} signed a document", EmployeeFile::find($file)->name, "/office/people/{$user->id}"));

        return $this->done('Document signed.');
    }

    public function destroyFile(Request $request, User $user, int $file): RedirectResponse
    {
        $this->notOwn($request, $user);
        $file = EmployeeFile::where('user_id', $user->id)->findOrFail($file);
        DB::transaction(function () use ($file) {
            AttachmentController::purge($file);
            $file->signatures()->delete();
            $file->delete();
        });

        return $this->done('File removed.');
    }

    public function storeReview(Request $request, User $user): RedirectResponse
    {
        $this->mayReview($request, $user);
        PerformanceReview::create([...$this->review($request), 'user_id' => $user->id, 'reviewer_id' => $request->user()->id, 'status' => 'draft']);

        return $this->done('Review saved as a draft.');
    }

    public function updateReview(Request $request, User $user, int $review): RedirectResponse
    {
        $this->draft($request, $user, $review)->update($this->review($request));

        return $this->done('Review updated.');
    }

    /** From here on the employee can read it, and nobody can change it. */
    public function shareReview(Request $request, User $user, int $review): RedirectResponse
    {
        $review = $this->draft($request, $user, $review);
        $review->update(['status' => 'shared']);
        $user->notify(new OfficeNotification('Your performance review is ready', $review->period, "/office/people/{$user->id}", mail: true));

        return $this->done('Review shared with the employee.');
    }

    public function signReview(Request $request, User $user, int $review): RedirectResponse
    {
        abort_unless($request->user()->is($user), 403);
        $data = $request->validate(['employee_comment' => ['nullable', 'string', 'max:5000'], 'signature' => ['required', new SignatureRule]]);
        $review = PerformanceReview::with('reviewer')->where('user_id', $user->id)->where('status', 'shared')->findOrFail($review);

        DB::transaction(function () use ($review, $request, $data) {
            $review->update(['status' => 'signed', 'employee_comment' => $data['employee_comment'] ?? null]);
            $review->sign($request, 'employee', json_encode($review->only('period', 'rating', 'achievements', 'improvements', 'goals', 'employee_comment')));
        });
        $review->reviewer?->notify(new OfficeNotification("{$user->name} signed the review", $review->period, "/office/people/{$user->id}"));

        return $this->done('Review signed.');
    }

    public function destroyReview(Request $request, User $user, int $review): RedirectResponse
    {
        $this->draft($request, $user, $review)->delete();

        return $this->done('Draft removed.');
    }

    /** Fills the list for joining or leaving with the usual steps. */
    public function startSteps(Request $request, User $user): RedirectResponse
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(['joining', 'leaving'])]])['kind'];

        if (EmployeeStep::where('user_id', $user->id)->where('kind', $kind)->doesntExist()) {
            foreach (config("office.{$kind}") as $title) {
                EmployeeStep::create(['user_id' => $user->id, 'kind' => $kind, 'title' => $title]);
            }
        }

        return $this->done('List started.');
    }

    public function storeStep(Request $request, User $user): RedirectResponse
    {
        EmployeeStep::create([...$request->validate(['kind' => ['required', Rule::in(['joining', 'leaving'])], 'title' => ['required', 'string', 'max:255']]), 'user_id' => $user->id]);

        return back();
    }

    public function toggleStep(Request $request, User $user, int $step): RedirectResponse
    {
        $step = EmployeeStep::where('user_id', $user->id)->findOrFail($step);
        $step->update($step->done_at ? ['done_at' => null, 'done_by' => null] : ['done_at' => now(), 'done_by' => $request->user()->id]);

        return back();
    }

    public function destroyStep(User $user, int $step): RedirectResponse
    {
        EmployeeStep::where('user_id', $user->id)->findOrFail($step)->delete();

        return back();
    }

    private function manages(User $me, User $user): bool
    {
        return $user->employeeProfile?->manager_id === $me->id;
    }

    private function mayReview(Request $request, User $user): void
    {
        $this->notOwn($request, $user);
        abort_unless($request->user()->can('people.manage') || $this->manages($request->user(), $user), 403);
    }

    private function draft(Request $request, User $user, int $review): PerformanceReview
    {
        $this->mayReview($request, $user);

        return PerformanceReview::where('user_id', $user->id)->where('status', 'draft')->findOrFail($review);
    }

    private function notOwn(Request $request, User $user): void
    {
        abort_if($request->user()->is($user), 403, 'Somebody else has to do this for your own file.');
    }

    private function review(Request $request): array
    {
        return $request->validate([
            'period' => ['required', 'string', 'max:60'], 'rating' => ['required', 'integer', 'between:1,5'],
            'achievements' => ['required', 'string', 'max:5000'], 'improvements' => ['nullable', 'string', 'max:5000'], 'goals' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
