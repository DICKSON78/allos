<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Services\EmployeeService;
use App\Support\Access;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
                    ...($manage ? ['staff_number' => $u->employeeProfile?->staff_number, 'started_on' => $u->started_on?->toDateString(), 'active' => $u->deactivated_at === null, 'role' => $u->roleName(), 'custom' => $u->custom_role !== null] : []),
                ]),
            'departments' => Department::with('lead:id,name')->withCount('members')->orderBy('name')->get(),
            'roles' => Access::roles(),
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

    /** A new colleague who did not come through recruitment. */
    public function store(Request $request, EmployeeService $employees): RedirectResponse
    {
        $access = $request->user()->can('users.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', Rule::unique('users')], 'phone' => ['nullable', 'string', 'max:40'],
            'job_title' => ['nullable', 'string', 'max:255'], 'department_id' => ['nullable', 'exists:departments,id'], 'started_on' => ['nullable', 'date'],
            ...($access ? ['role' => ['required', Rule::in(Access::roles())]] : []),
        ]);
        $role = $access ? $data['role'] : null;
        unset($data['role']);
        // The password is stored as a hash, so this is the one time it can be shown.
        Inertia::flash('accounts', [$employees->create($request->user(), $data, $role)['account']]);

        return $this->done('Employee added.');
    }

    /** A table of new employees: every line becomes an account, or none when a line is wrong. */
    public function import(Request $request, EmployeeService $employees): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:1024']]);
        $rows = Csv::read($request->file('file'), ['name', 'email', 'role'], 100);
        $roles = Access::roles();
        $departments = Department::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [Str::lower($name) => $id]);
        $people = [];

        foreach ($rows as $i => $row) {
            $role = collect($roles)->first(fn ($r) => Str::lower($r) === Str::lower((string) $row['role']));
            $department = isset($row['department']) ? $departments[Str::lower($row['department'])] ?? false : null;
            $email = Str::lower((string) $row['email']);
            $problem = match (true) {
                ! $row['name'] => 'the name is missing',
                Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails() => 'the email is not valid',
                User::where('email', $email)->exists() => "{$email} already has an account",
                isset($people[$email]) => "{$email} is there twice",
                ! $role => 'the role must be one of '.implode(', ', $roles),
                $department === false => "there is no department called {$row['department']}",
                isset($row['started_on']) && Validator::make($row, ['started_on' => ['date_format:Y-m-d']])->fails() => 'write the date like 2026-01-31',
                default => null,
            };

            if ($problem) {
                throw ValidationException::withMessages(['file' => 'Line '.($i + 2).": {$problem}. Nobody was added."]);
            }

            $people[$email] = ['role' => $role, 'data' => [
                'name' => mb_substr($row['name'], 0, 255), 'email' => $email, 'phone' => mb_substr((string) ($row['phone'] ?? ''), 0, 40) ?: null, 'department_id' => $department,
                'job_title' => mb_substr((string) ($row['job_title'] ?? ''), 0, 255) ?: null, 'started_on' => $row['started_on'] ?? null,
            ]];
        }

        $accounts = DB::transaction(fn () => array_map(fn ($p) => $employees->create($request->user(), $p['data'], $p['role'])['account'], array_values($people)));
        Inertia::flash('accounts', $accounts);

        return $this->done(count($accounts).' employees added.');
    }

    public function importTemplate(): StreamedResponse
    {
        return Csv::download('new-employees', ['name', 'email', 'role', 'phone', 'department', 'job_title', 'started_on'],
            [['Asha Juma', 'name@example.com', 'Staff', '0712 000 000', Department::orderBy('name')->value('name'), 'Accountant', today()->toDateString()]]);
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
