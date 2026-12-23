<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['', 'projects', 'my-tasks', 'chat', 'chat/threads', 'chat/mentions', 'chat/saved', 'chat/drafts', 'chat/browse', 'chat/groups', 'chat/apps', 'people', 'attendance', 'leave', 'expenses', 'purchases', 'documents', 'assets', 'calendar', 'announcements', 'visitors', 'notifications', 'my-pay', 'loans', 'overtime', 'timesheets', 'attendance/corrections', 'my-equipment', 'asset-requests'];

    private const RESTRICTED = ['finance' => ['Admin', 'Finance', 'Director'], 'accounts' => ['Admin', 'Finance', 'Director'], 'ageing' => ['Admin', 'Finance', 'Director'], 'ageing/export?side=clients' => ['Admin', 'Finance', 'Director'], 'finance-report' => ['Admin', 'Finance', 'Director'], 'finance-report/export' => ['Admin', 'Finance', 'Director'], 'bills' => ['Admin', 'Manager', 'Finance', 'Director'], 'bills/create' => ['Admin', 'Finance'], 'suppliers' => ['Admin', 'Finance'], 'recurring-invoices' => ['Admin', 'Finance'], 'recurring-invoices/create' => ['Admin', 'Finance'], 'invoices' => ['Admin', 'Finance'], 'invoices/create' => ['Admin', 'Finance'], 'leads' => ['Admin', 'Manager'], 'clients' => ['Admin', 'Manager'], 'follow-ups' => ['Admin', 'Manager'], 'quotations' => ['Admin', 'Manager'], 'quotations/create' => ['Admin', 'Manager'], 'price-list' => ['Admin', 'Manager'], 'sales-report' => ['Admin', 'Manager'], 'leads/export' => ['Admin', 'Manager'], 'posts' => ['Admin', 'Manager'], 'portfolio' => ['Admin', 'Manager'], 'vacancies' => ['Admin', 'Manager', 'HR'], 'candidates' => ['Admin', 'Manager', 'HR'], 'candidates/export' => ['Admin', 'Manager', 'HR'], 'recruitment-report' => ['Admin', 'Manager', 'HR'], 'offers' => ['Admin', 'HR', 'Finance', 'Director'], 'reports' => ['Admin', 'Manager', 'HR', 'Finance', 'Director'], 'budgets' => ['Admin', 'Manager', 'Finance', 'Director'], 'people/import-template' => ['Admin'], 'payroll/employees/import-template' => ['Admin', 'HR', 'Finance', 'Director'], 'attendance/team' => ['Admin', 'Manager', 'HR', 'Director'], 'attendance/report' => ['Admin', 'Manager', 'HR', 'Director'], 'attendance/export' => ['Admin', 'Manager', 'HR', 'Director'], 'schedule' => ['Admin', 'HR'], 'asset-maintenance' => ['Admin', 'HR', 'Finance'], 'asset-audits' => ['Admin', 'HR', 'Finance'], 'asset-setup' => ['Admin', 'HR', 'Finance'], 'stock' => ['Admin', 'HR', 'Finance'], 'assets/export' => ['Admin', 'HR', 'Finance'], 'payroll' => ['Admin', 'HR', 'Finance', 'Director'], 'settings' => ['Admin']];

    public static function roles(): array
    {
        return [['Admin'], ['Manager'], ['HR'], ['Finance'], ['Staff'], ['Director']];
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
        $this->get('/office')->assertRedirect('/login');
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_deactivated_people_are_signed_out_and_cannot_log_in(): void
    {
        $user = $this->person();
        $this->actingAs($user)->get('/office')->assertOk();
        $user->update(['deactivated_at' => now()]);
        $this->get('/office')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_invitation_creates_an_account_once(): void
    {
        Notification::fake();
        $this->actingAs($this->person('HR'))->post('/office/invitations', ['email' => 'new@allos.test', 'role' => 'Admin'])->assertForbidden();
        $this->actingAs($this->person('Admin'))->post('/office/invitations', ['email' => 'new@allos.test', 'role' => 'Finance'])->assertSessionHasNoErrors();
        $url = null;
        Notification::assertSentOnDemand(InvitationNotification::class, function ($n) use (&$url) {
            $url = $n->toMail(new \stdClass)->actionUrl;

            return true;
        });
        auth()->logout();

        $this->get($url)->assertOk();
        $this->get('/invitation/wrong')->assertNotFound();
        $this->post($url, ['name' => 'New Person', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])->assertRedirect('/office');
        $this->assertTrue(User::firstWhere('email', 'new@allos.test')->hasRole('Finance'));
        $this->assertSame(0, Invitation::count());
        auth()->logout();
        $this->get($url)->assertNotFound();
    }

    public function test_admin_cannot_change_own_access(): void
    {
        $admin = $this->person('Admin');
        $this->actingAs($admin)->put("/office/people/{$admin->id}/access", ['role' => 'Staff', 'active' => false])->assertSessionHasErrors('role');
        $this->assertTrue($admin->fresh()->hasRole('Admin'));
    }
}
