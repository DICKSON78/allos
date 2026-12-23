<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Folder;
use App\Models\User;
use App\Services\EmployeeService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/** Which modules open for a role, and for one person. */
class AccessController extends Controller
{
    public function index(Request $request): Response
    {
        $people = User::with('department:id,name', 'roles.permissions:id,name', 'permissions:id,name')->orderByRaw('deactivated_at IS NOT NULL')->orderBy('name')->get();
        $roles = Role::with('permissions:id,name')->get()->keyBy('name');

        return Inertia::render('office/access', [
            'modules' => collect(config('office.modules'))->map(fn ($m, $key) => [
                'key' => $key, 'label' => $m['label'], 'icon' => $m['icon'], 'open' => $m['open'],
                'permissions' => collect($m['permissions'] ?? [])->map(fn ($label, $name) => ['name' => $name, 'label' => $label])->values(),
            ])->values(),
            'roles' => collect(Access::roles())->map(fn ($name) => [
                'id' => $roles[$name]->id, 'name' => $name, 'permissions' => $roles[$name]->permissions->pluck('name'),
                'people' => $people->filter(fn ($p) => $p->custom_role === null && $p->roleName() === $name)->count(), 'own' => ! array_key_exists($name, config('office.roles')),
            ]),
            'people' => $people->map(fn (User $u) => [
                ...$u->only('id', 'name', 'email', 'job_title'), 'department' => $u->department?->name, 'role' => $u->roleName(), 'custom' => $u->custom_role !== null,
                'permissions' => $u->getAllPermissions()->pluck('name')->values(), 'active' => $u->deactivated_at === null, 'waiting' => (bool) $u->must_change_password,
            ]),
            'history' => Activity::where('subject_type', (new User)->getMorphClass())->with('user:id,name')->latest('id')->limit(100)->get(),
            'admin' => $request->user()->hasRole('Admin'),
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $this->onlyAdmin($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:60', 'regex:/^[\pL\pN][\pL\pN &\/-]*$/u', Rule::unique('roles')], 'from' => ['required', Rule::in(array_diff(Access::roles(), ['Admin']))]]);
        DB::transaction(fn () => Role::create(['name' => $data['name']])->syncPermissions(Role::findByName($data['from'])->permissions));
        $request->user()->record("made the role {$data['name']}");

        return $this->done('Role added. Now choose its modules.');
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        $this->onlyAdmin($request);
        abort_if($role->name === 'Admin', 422, 'Administrators always have everything.');
        $wanted = Access::complete($this->permissions($request));
        $had = $role->permissions->pluck('name')->all();
        $role->syncPermissions($wanted);

        if (array_diff($wanted, $had) || array_diff($had, $wanted)) {
            $request->user()->record($this->change("changed the role {$role->name}", $had, $wanted));
        }

        return $this->done("Saved. It applies to everybody with the role {$role->name}.");
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse
    {
        $this->onlyAdmin($request);
        $problem = match (true) {
            array_key_exists($role->name, config('office.roles')) => 'This role belongs to the system.',
            User::role($role->name)->exists() || User::where('custom_role', $role->name)->exists() => 'Give the people with this role another one first.',
            Folder::whereJsonContains('roles', $role->name)->exists() => 'A folder under Documents is open for this role. Change the folder first.',
            default => null,
        };

        if ($problem) {
            throw ValidationException::withMessages(['role' => $problem]);
        }

        $role->delete();
        $request->user()->record("removed the role {$role->name}");

        return $this->done('Role removed.');
    }

    public function updatePerson(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(Access::roles())], 'custom' => ['required', 'boolean'], 'active' => ['required', 'boolean']]);

        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own access.']);
        }

        $had = $user->getAllPermissions()->pluck('name')->all();
        DB::transaction(function () use ($request, $user, $data, $had) {
            Access::give($request->user(), $user, $data['role'], $data['custom'] ? $this->permissions($request) : null);
            $user->update(['deactivated_at' => $data['active'] ? null : ($user->deactivated_at ?? now())]);
            $now = $user->fresh()->getAllPermissions()->pluck('name')->all();
            $user->record($this->change("set the access of {$user->name} to ".($data['custom'] ? "their own, from {$data['role']}" : $data['role']).($data['active'] ? '' : ', cannot sign in'), $had, $now));
        });

        return $this->done('Access updated.');
    }

    /** For somebody who cannot get in and has no email yet. */
    public function password(Request $request, User $user, EmployeeService $employees): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, 'Change your own password under Settings.');
        Access::mayTouch($request->user(), $user);
        Inertia::flash('accounts', [$employees->newPassword($user)]);
        $user->record("gave {$user->name} a new first password");

        return $this->done('New password made.');
    }

    /** @return list<string> */
    private function permissions(Request $request): array
    {
        return $request->validate(['permissions' => ['present', 'array'], 'permissions.*' => [Rule::in(config('office.permissions'))]])['permissions'];
    }

    private function change(string $text, array $had, array $now): string
    {
        $labels = collect(config('office.modules'))->flatMap(fn ($m) => [...($m['open'] ? [$m['open'] => $m['label']] : []), ...($m['permissions'] ?? [])]);
        $names = fn ($list) => collect($list)->map(fn ($p) => $labels[$p] ?? $p)->implode(', ');
        $added = array_diff($now, $had);
        $gone = array_diff($had, $now);

        return $text.($added ? '. Added: '.$names($added) : '').($gone ? '. Taken away: '.$names($gone) : '');
    }

    /** A role changes many people at once, so this stays with administrators. */
    private function onlyAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an administrator can change roles.');
    }
}
