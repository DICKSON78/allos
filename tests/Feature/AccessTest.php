<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LoginGuard;
use Database\Seeders\OfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['', 'approvals', 'approvals/mine', 'approvals/decided', 'my-signature', 'projects', 'my-tasks', 'chat', 'chat/threads', 'chat/mentions', 'chat/saved', 'chat/drafts', 'chat/browse', 'chat/groups', 'chat/apps', 'people', 'attendance', 'leave', 'expenses', 'purchases', 'purchases/orders', 'purchases/receipts', 'documents', 'assets', 'calendar', 'meetings', 'meetings/rooms', 'announcements', 'visitors', 'notifications', 'my-pay', 'loans', 'overtime', 'timesheets', 'attendance/corrections', 'my-equipment', 'asset-requests', 'interviews', 'assessments'];

    private const RESTRICTED = ['purchases/report' => ['Admin', 'Manager', 'Finance', 'Director'], 'purchases/report/export' => ['Admin', 'Manager', 'Finance', 'Director'], 'purchases/orders/create' => ['Admin', 'Finance'], 'finance' => ['Admin', 'Finance', 'Director'], 'accounts' => ['Admin', 'Finance', 'Director'], 'ageing' => ['Admin', 'Finance', 'Director'], 'ageing/export?side=clients' => ['Admin', 'Finance', 'Director'], 'finance-report' => ['Admin', 'Finance', 'Director'], 'finance-report/export' => ['Admin', 'Finance', 'Director'], 'bills' => ['Admin', 'Manager', 'Finance', 'Director'], 'bills/create' => ['Admin', 'Finance'], 'suppliers' => ['Admin', 'Finance'], 'recurring-invoices' => ['Admin', 'Finance'], 'recurring-invoices/create' => ['Admin', 'Finance'], 'invoices' => ['Admin', 'Finance'], 'invoices/create' => ['Admin', 'Finance'], 'crm' => ['Admin', 'Manager'], 'deals' => ['Admin', 'Manager'], 'contacts' => ['Admin', 'Manager'], 'crm/setup' => ['Admin', 'Manager'], 'crm/duplicates' => ['Admin', 'Manager'], 'crm/emails' => ['Admin', 'Manager'], 'crm/templates' => ['Admin', 'Manager'], 'crm/campaigns' => ['Admin', 'Manager'], 'crm/campaigns/create' => ['Admin', 'Manager'], 'crm/automation' => ['Admin', 'Manager'], 'leads' => ['Admin', 'Manager'], 'clients' => ['Admin', 'Manager'], 'follow-ups' => ['Admin', 'Manager'], 'quotations' => ['Admin', 'Manager'], 'quotations/create' => ['Admin', 'Manager'], 'price-list' => ['Admin', 'Manager'], 'sales-report' => ['Admin', 'Manager'], 'leads/export' => ['Admin', 'Manager'], 'posts' => ['Admin', 'Manager'], 'portfolio' => ['Admin', 'Manager'], 'vacancies' => ['Admin', 'Manager', 'HR'], 'candidates' => ['Admin', 'Manager', 'HR'], 'candidates/export' => ['Admin', 'Manager', 'HR'], 'recruitment-report' => ['Admin', 'Manager', 'HR'], 'offers' => ['Admin', 'HR', 'Finance', 'Director'], 'reports' => ['Admin', 'Manager', 'HR', 'Finance', 'Director'], 'budgets' => ['Admin', 'Manager', 'Finance', 'Director'], 'people/import-template' => ['Admin'], 'payroll/employees/import-template' => ['Admin', 'HR', 'Finance', 'Director'], 'attendance/team' => ['Admin', 'Manager', 'HR', 'Director'], 'attendance/report' => ['Admin', 'Manager', 'HR', 'Director'], 'attendance/export' => ['Admin', 'Manager', 'HR', 'Director'], 'schedule' => ['Admin', 'HR'], 'asset-maintenance' => ['Admin', 'HR', 'Finance'], 'asset-audits' => ['Admin', 'HR', 'Finance'], 'asset-setup' => ['Admin', 'HR', 'Finance'], 'stock' => ['Admin', 'HR', 'Finance'], 'assets/export' => ['Admin', 'HR', 'Finance'], 'payroll' => ['Admin', 'HR', 'Finance', 'Director'], 'access' => ['Admin'], 'reception' => ['Admin', 'Manager', 'HR', 'Receptionist'], 'reception/visits' => ['Admin', 'Manager', 'HR', 'Receptionist'], 'reception/people' => ['Admin', 'Manager', 'HR', 'Receptionist'], 'reception/messages' => ['Admin', 'Manager', 'HR', 'Receptionist'], 'reception/parcels' => ['Admin', 'Manager', 'HR', 'Receptionist'], 'settings' => ['Admin'], 'approvals/levels' => ['Admin']];

    public static function roles(): array
    {
        return [['Admin'], ['Manager'], ['HR'], ['Finance'], ['Staff'], ['Director'], ['Receptionist']];
    }

    #[DataProvider('roles')]
    public function test_each_role_opens_only_its_pages(string $role): void
    {
        $user = $this->person($role);
        $this->actingAs($user);

        foreach (self::PAGES as $page) {
            $this->get("/office/{$page}")->assertOk();
        }

        foreach (self::RESTRICTED as $page => $allowed) {
            $this->get("/office/{$page}")->assertStatus(in_array($role, $allowed, true) ? 200 : 403);
        }
    }

    public function test_guests_go_to_login_and_cannot_register(): void
    {
        $this->get('/office')->assertNotFound()->assertDontSee('login-management');
        $this->withCookie(LoginGuard::COOKIE, '{"id":"x","users":[1]}')->get('/office')->assertRedirect('/login-management');
        $this->get('/login')->assertNotFound();
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_deactivated_people_are_signed_out_and_cannot_log_in(): void
    {
        $user = $this->person();
        $this->actingAs($user)->get('/office')->assertOk();
        $user->update(['deactivated_at' => now()]);
        $this->get('/office')->assertRedirect('/login-management');
        $this->assertGuest();
        $this->post('/login-management', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_a_new_employee_gets_an_account_and_chooses_a_password(): void
    {
        $form = ['name' => 'New Person', 'email' => 'New@allos.test', 'job_title' => 'Accountant', 'started_on' => '2026-02-02'];
        $this->actingAs($this->person())->post('/office/people', $form)->assertForbidden();
        // HR opens accounts, and an administrator decides about more than the usual access.
        $admin = $this->person('Admin');
        $this->actingAs($this->person('HR'))->post('/office/people', [...$form, 'role' => 'Admin'])->assertSessionHasNoErrors();
        $user = User::firstWhere('email', 'new@allos.test');
        $this->assertSame(['Staff', '2026-02-02', true], [$user->roleName(), $user->started_on->toDateString(), $user->must_change_password]);
        $this->assertStringContainsString("person={$user->id}", $admin->notifications()->sole()->data['url']);
        $first = session('inertia.flash_data')['accounts'][0]['password'];
        $this->post('/office/people', $form)->assertSessionHasErrors('email');

        auth()->logout();
        $this->post('/login-management', ['email' => 'new@allos.test', 'password' => $first]);
        $this->assertAuthenticatedAs($user);
        $this->get('/office')->assertRedirect('/new-password');
        $this->get('/settings/profile')->assertRedirect('/new-password');
        $this->getJson('/office/chat')->assertForbidden();
        $this->get('/new-password')->assertOk();
        $this->post('/new-password', ['password' => $first, 'password_confirmation' => $first])->assertSessionHasErrors('password');
        $this->post('/new-password', ['password' => 'My-own-2026-password', 'password_confirmation' => 'My-own-2026-password'])->assertRedirect('/office');
        $this->get('/office')->assertOk();
        $this->get('/new-password')->assertRedirect('/office');
        $this->post('/new-password', ['password' => 'Another-2026-one', 'password_confirmation' => 'Another-2026-one'])->assertForbidden();
    }

    public function test_modules_are_opened_and_closed_for_a_role_and_for_one_person(): void
    {
        [$admin, $staff, $other] = [$this->person('Admin'), $this->person(), $this->person()];
        $role = Role::findByName('Staff');
        $this->actingAs($staff)->get('/office/access')->assertForbidden();
        $this->actingAs($admin)->get('/office/access')->assertOk();
        // Closing expenses for the role closes it for everybody who has the role.
        $left = $role->permissions->pluck('name')->reject(fn ($p) => $p === 'open.expenses')->values()->all();
        $this->put("/office/access/roles/{$role->id}", ['permissions' => $left])->assertSessionHasNoErrors();
        $this->actingAs($staff->fresh())->get('/office/expenses')->assertForbidden();
        $this->post('/office/expenses', [])->assertForbidden();
        $this->get('/office/purchases')->assertOk();

        // One person gets a list of their own. Working in a module opens it.
        $person = "/office/access/people/{$staff->id}";
        $this->actingAs($admin)->put($person, ['role' => 'Staff', 'custom' => true, 'active' => true, 'permissions' => ['open.expenses', 'documents.manage']])->assertSessionHasNoErrors();
        $staff = $staff->fresh();
        $this->assertEqualsCanonicalizing(['open.expenses', 'documents.manage', 'open.documents'], $staff->getAllPermissions()->pluck('name')->all());
        $this->assertSame(['Staff', true], [$staff->roleName(), User::permission('documents.manage')->whereKey($staff->id)->exists()]);
        $this->actingAs($staff);

        foreach (['', 'expenses', 'documents', 'announcements', 'notifications', "people/{$staff->id}"] as $page) {
            $this->assertSame(200, $this->get("/office/{$page}")->status(), "own access: /office/{$page}");
        }

        foreach (['chat', 'projects', 'my-tasks', 'people', "people/{$other->id}", 'leave', 'calendar', 'visitors', 'assets', 'loans', 'purchases'] as $page) {
            $this->assertSame(403, $this->get("/office/{$page}")->status(), "own access: /office/{$page}");
        }

        $this->put('/office/chat/status', ['text' => 'Busy'])->assertSessionHasNoErrors();
        $this->get('/office')->assertInertia(fn ($page) => $page->missing('stats.Open tasks')->where('auth.roles', ['Staff']));

        // Back to exactly the role, and the change is on record.
        $this->actingAs($admin)->put($person, ['role' => 'Finance', 'custom' => false, 'active' => true])->assertSessionHasNoErrors();
        $this->assertSame([null, true, 0], [$staff->fresh()->custom_role, $staff->fresh()->hasRole('Finance'), $staff->fresh()->permissions()->count()]);
        $this->assertSame(2, $staff->activities()->count());
        $this->put($person, ['role' => 'Admin', 'custom' => true, 'active' => true, 'permissions' => []])->assertSessionHasErrors('role');

        // Seeding again keeps what was chosen.
        $this->seed(OfficeSeeder::class);
        $this->assertFalse($role->fresh()->hasPermissionTo('open.expenses'));
    }

    public function test_own_roles_are_added_and_removed_by_administrators_only(): void
    {
        [$admin, $staff, $keeper] = [$this->person('Admin'), $this->person(), $this->person('HR')];
        $this->actingAs($admin)->post('/office/access/roles', ['name' => 'Store keeper', 'from' => 'Staff'])->assertSessionHasNoErrors();
        $this->post('/office/access/roles', ['name' => 'Boss', 'from' => 'Admin'])->assertSessionHasErrors('from');
        $role = Role::findByName('Store keeper');
        $this->put("/office/access/roles/{$role->id}", ['permissions' => ['assets.manage']])->assertSessionHasNoErrors();
        $this->put('/office/access/roles/'.Role::findByName('Admin')->id, ['permissions' => []])->assertStatus(422);
        $this->put("/office/access/people/{$staff->id}", ['role' => 'Store keeper', 'custom' => false, 'active' => true])->assertSessionHasNoErrors();
        $this->actingAs($staff->fresh())->get('/office/stock')->assertOk();
        $this->get('/office/chat')->assertForbidden();
        $this->actingAs($admin)->delete("/office/access/roles/{$role->id}")->assertSessionHasErrors('role');

        // Somebody who manages accounts without being an administrator cannot climb higher with it.
        $this->put("/office/access/people/{$keeper->id}", ['role' => 'HR', 'custom' => true, 'active' => true, 'permissions' => ['users.manage', 'people.manage']])->assertSessionHasNoErrors();
        $this->actingAs($keeper->fresh());
        $this->put("/office/access/people/{$staff->id}", ['role' => 'Staff', 'custom' => false, 'active' => true])->assertSessionHasNoErrors();
        $this->put("/office/access/people/{$staff->id}", ['role' => 'Admin', 'custom' => false, 'active' => true])->assertSessionHasErrors('role');
        $this->put("/office/access/people/{$staff->id}", ['role' => 'Staff', 'custom' => true, 'active' => true, 'permissions' => ['settings.manage']])->assertSessionHasErrors('role');
        $this->put("/office/access/people/{$admin->id}", ['role' => 'Staff', 'custom' => false, 'active' => false])->assertSessionHasErrors('role');
        $this->post("/office/access/people/{$admin->id}/password")->assertSessionHasErrors('role');
        $this->put("/office/access/roles/{$role->id}", ['permissions' => ['users.manage']])->assertForbidden();
        $this->post('/office/people', ['name' => 'X', 'email' => 'x@allos.test', 'role' => 'Admin'])->assertSessionHasErrors('role');
        $this->assertFalse(User::where('email', 'x@allos.test')->exists());
        $this->post("/office/access/people/{$staff->id}/password")->assertSessionHasNoErrors();
        $this->assertTrue($staff->fresh()->must_change_password);

        $this->actingAs($admin)->delete("/office/access/roles/{$role->id}")->assertSessionHasNoErrors();
        $this->assertNull(Role::firstWhere('name', 'Store keeper'));
    }

    public function test_admin_cannot_change_own_access(): void
    {
        $admin = $this->person('Admin');
        $this->actingAs($admin)->put("/office/access/people/{$admin->id}", ['role' => 'Staff', 'custom' => false, 'active' => false])->assertSessionHasErrors('role');
        $this->assertTrue($admin->fresh()->hasRole('Admin'));
    }
}
