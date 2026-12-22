<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Invitation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PeopleController extends Controller
{
    public function index(Request $request): Response
    {
        $manage = $request->user()->can('people.manage');

        return Inertia::render('office/people', [
            'people' => User::with('department:id,name', 'roles:id,name')->when(! $manage, fn ($q) => $q->active())->orderBy('name')->get()
                ->map(fn (User $u) => [
                    ...$u->only('id', 'name', 'email', 'phone', 'job_title', 'department_id', 'department'),
                    ...($manage ? ['started_on' => $u->started_on?->toDateString(), 'active' => $u->deactivated_at === null, 'role' => $u->roles->first()?->name] : []),
                ]),
            'departments' => Department::with('lead:id,name')->withCount('members')->orderBy('name')->get(),
            'invitations' => $request->user()->can('users.manage') ? Invitation::latest('id')->get(['id', 'email', 'role', 'expires_at']) : [],
            'roles' => array_keys(config('office.roles')),
            'users' => User::options(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $user->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'started_on' => ['nullable', 'date'],
        ]));

        return $this->done('Employee updated.');
    }

    public function updateAccess(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(config('office.roles')))], 'active' => ['required', 'boolean']]);

        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own access.']);
        }

        DB::transaction(function () use ($user, $data) {
            $user->syncRoles([$data['role']]);
            $user->update(['deactivated_at' => $data['active'] ? null : ($user->deactivated_at ?? now())]);
        });

        return $this->done('Access updated.');
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users')],
            'role' => ['required', Rule::in(array_keys(config('office.roles')))],
            'department_id' => ['nullable', 'exists:departments,id'],
            'job_title' => ['nullable', 'string', 'max:255'],
        ]);
        $token = Str::random(48);
        $email = Str::lower($data['email']);
        Invitation::updateOrCreate(['email' => $email], [
            ...$data, 'email' => $email, 'token' => hash('sha256', $token), 'invited_by' => $request->user()->id, 'expires_at' => now()->addDays(7),
        ]);
        $url = url("/invitation/{$token}");
        $sent = Setting::canSendMail();

        try {
            Notification::route('mail', $email)->notify(new InvitationNotification($url, $request->user()->name));
        } catch (TransportExceptionInterface $e) {
            report($e);
            $sent = false;
        }

        // Only a hash is stored, so this is the one time the link can be shown.
        Inertia::flash('invitation', ['url' => $url, 'email' => $email, 'sent' => $sent]);

        return $this->done('Invitation created.');
    }

    public function revoke(Invitation $invitation): RedirectResponse
    {
        $invitation->delete();

        return $this->done('Invitation revoked.');
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        Department::create($this->department($request));

        return $this->done('Department added.');
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        $department->update($this->department($request, $department));

        return $this->done('Department updated.');
    }

    public function destroyDepartment(Department $department): RedirectResponse
    {
        $department->delete();

        return $this->done('Department removed.');
    }

    private function department(Request $request, ?Department $department = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('departments')->ignore($department)],
            'lead_id' => ['nullable', $this->activeUser()],
        ]);
    }
}
