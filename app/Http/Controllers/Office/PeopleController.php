<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Invitation;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\InvitationNotification;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PeopleController extends Controller
{
    public function index(Request $request): Response
    {
        $manage = $request->user()->can('people.manage');

        return Inertia::render('office/people', [
            'people' => User::with('department:id,name', 'roles:id,name', 'employeeProfile:user_id,staff_number,manager_id')->when(! $manage, fn ($q) => $q->active())->orderBy('name')->get()
                ->map(fn (User $u) => [
                    ...$u->only('id', 'name', 'email', 'phone', 'job_title', 'department_id', 'department'),
                    'file' => $manage || $u->id === $request->user()->id || $u->employeeProfile?->manager_id === $request->user()->id,
                    ...($manage ? ['staff_number' => $u->employeeProfile?->staff_number, 'started_on' => $u->started_on?->toDateString(), 'active' => $u->deactivated_at === null, 'role' => $u->roles->first()?->name] : []),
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
        $made = $this->makeInvitation($request->user(), $data);

        // Only a hash is stored, so this is the one time the link can be shown.
        Inertia::flash('invitation', $made);

        return $this->done('Invitation created.');
    }

    /** A table of new employees: every line gets an invitation, or none when a line is wrong. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:1024']]);
        $rows = Csv::read($request->file('file'), ['email', 'role'], 100);
        $roles = array_keys(config('office.roles'));
        $departments = Department::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [Str::lower($name) => $id]);
        $people = [];

        foreach ($rows as $i => $row) {
            $role = collect($roles)->first(fn ($r) => Str::lower($r) === Str::lower((string) $row['role']));
            $department = isset($row['department']) ? $departments[Str::lower($row['department'])] ?? false : null;
            $email = Str::lower((string) $row['email']);
            $problem = match (true) {
                Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails() => 'the email is not valid',
                User::where('email', $email)->exists() => "{$email} already has an account",
                isset($people[$email]) => "{$email} is there twice",
                ! $role => 'the role must be one of '.implode(', ', $roles),
                $department === false => "there is no department called {$row['department']}",
                default => null,
            };

            if ($problem) {
                throw ValidationException::withMessages(['file' => 'Line '.($i + 2).": {$problem}. Nobody was invited."]);
            }

            $people[$email] = ['email' => $email, 'role' => $role, 'department_id' => $department, 'job_title' => mb_substr((string) ($row['job_title'] ?? ''), 0, 255) ?: null];
        }

        Inertia::flash('invitations', array_values(array_map(fn ($p) => $this->makeInvitation($request->user(), $p), $people)));

        return $this->done(count($people).' invitations created.');
    }

    public function importTemplate(): StreamedResponse
    {
        return Csv::download('new-employees', ['email', 'role', 'department', 'job_title'], [['name@example.com', 'Staff', Department::orderBy('name')->value('name'), 'Accountant']]);
    }

    /** @return array{url: string, email: string, sent: bool} */
    private function makeInvitation(User $by, array $data): array
    {
        $token = Str::random(48);
        $email = Str::lower($data['email']);
        Invitation::updateOrCreate(['email' => $email], [
            ...$data, 'email' => $email, 'token' => hash('sha256', $token), 'invited_by' => $by->id, 'expires_at' => now()->addDays(7),
        ]);
        $url = url("/invitation/{$token}");
        $sent = Setting::canSendMail();

        try {
            Notification::route('mail', $email)->notify(new InvitationNotification($url, $by->name));
        } catch (TransportExceptionInterface $e) {
            report($e);
            $sent = false;
        }

        return ['url' => $url, 'email' => $email, 'sent' => $sent];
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
