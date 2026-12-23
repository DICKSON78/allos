<?php

namespace Tests\Feature;

use App\Models\LoginBlock;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\LoginGuard;
use Database\Seeders\OfficeSeeder;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Tests\TestCase;

class LoginGuardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(OfficeSeeder::class);
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'asha@example.com']);
        $this->user->assignRole('Staff');
        Setting::put(['login_account_tries' => 3, 'login_address_tries' => 5, 'login_minutes' => 30]);
    }

    private function try(string $ip, string $password = 'wrong', string $email = 'asha@example.com')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->from('/login-management')->post('/login-management', ['email' => $email, 'password' => $password]);
    }

    private function cookieOf($response): string
    {
        return $response->getCookie(LoginGuard::COOKIE)->getValue();
    }

    public function test_strangers_do_not_find_the_sign_in_page(): void
    {
        foreach (['/office', '/office/people', '/settings/profile', '/two-factor', '/new-password', '/user/confirm-password', '/login', '/forgot-password', '/manage'] as $path) {
            $this->get($path)->assertNotFound()->assertDontSee('login-management')->assertInertia(fn ($p) => $p->where('office', false)->has('company')->where('auth.user', null));
        }

        foreach (['/', '/careers', '/contact', '/sitemap.xml'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('login-management');
        }

        $this->assertStringNotContainsString('office', (string) file_get_contents(public_path('robots.txt')));
        $this->get('/login-management')->assertOk()->assertSee('noindex');
        $cookie = $this->cookieOf($this->try('10.0.0.1', 'password')->assertRedirect('/office'));
        auth()->logout();
        $this->withCookie(LoginGuard::COOKIE, $cookie)->get('/office/people')->assertRedirect('/login-management');
        // A cookie that somebody wrote themselves is worth nothing.
        $this->withUnencryptedCookie(LoginGuard::COOKIE, '{"id":"x","users":[1]}')->get('/office')->assertNotFound();
    }

    public function test_an_account_is_closed_to_strangers_but_open_on_a_known_device(): void
    {
        $cookie = $this->cookieOf($this->try('10.0.0.1', 'password'));
        $this->post('/logout');
        $this->withCookie(LoginGuard::COOKIE, '');

        foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3'] as $ip) {
            $this->try($ip)->assertSessionHasErrors(['email' => trans('auth.failed')]);
        }

        $block = LoginBlock::sole();
        $this->assertSame(['account', 'asha@example.com', 3], [$block->kind, $block->value, $block->tries]);
        Notification::assertSentTo($this->user, OfficeNotification::class, fn ($n) => $n->title === 'Somebody tries to get into your account');
        // Even the right password does not help a stranger now.
        $this->try('4.4.4.4', 'password')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(1, $block->refresh()->refused);

        $this->withCookie(LoginGuard::COOKIE, $cookie);
        $this->try('4.4.4.4', 'password')->assertRedirect('/office');
        $this->assertAuthenticatedAs($this->user);
        $this->post('/logout');

        // A known device has a limit of its own.
        foreach (range(1, 3) as $i) {
            $this->try("5.5.5.{$i}");
        }

        $this->try('5.5.5.9', 'password')->assertSessionHasErrors('email');
        $this->assertSame(1, LoginBlock::where('kind', 'device')->count());
    }

    public function test_unknown_accounts_get_the_same_answers(): void
    {
        $answers = fn (string $email) => collect(range(1, 4))->map(function ($i) use ($email) {
            return $this->withServerVariables(['REMOTE_ADDR' => '9.9.'.strlen($email).".{$i}"])->postJson('/login-management', ['email' => $email, 'password' => 'wrong'])->assertStatus(422)->json('errors.email.0');
        })->all();
        $this->assertSame($answers('asha@example.com'), $answers('nobody@example.org'));

        $reset = function (string $email) {
            $this->post('/login-management/forgot-password', ['email' => $email])->assertSessionHasNoErrors();

            return session('status');
        };
        $this->assertSame($reset('asha@example.com'), $reset('nobody@example.org'));
        foreach (range(1, 4) as $i) {
            $this->post('/login-management/forgot-password', ['email' => "x{$i}@example.org"]);
        }
        $this->post('/login-management/forgot-password', ['email' => 'y@example.org'])->assertTooManyRequests();
    }

    public function test_an_address_that_tries_many_accounts_is_blocked_longer_each_time(): void
    {
        $this->freezeSecond();
        foreach (range(1, 5) as $i) {
            $this->try('7.7.7.7', 'wrong', "person{$i}@example.org");
        }
        $first = LoginBlock::sole();
        $this->assertSame(['address', '7.7.7.7', 30], [$first->kind, $first->value, (int) now()->diffInMinutes($first->until)]);
        $this->try('7.7.7.7', 'password')->assertSessionHasErrors('email');
        $this->try('7.7.7.8', 'password')->assertRedirect('/office');
        auth()->logout();
        $this->withCookie(LoginGuard::COOKIE, '');

        $this->travel(61)->minutes();
        foreach (range(1, 5) as $i) {
            $this->try('7.7.7.7', 'wrong', "person{$i}@example.org");
        }
        $this->assertSame(60, (int) now()->diffInMinutes(LoginBlock::latest('id')->first()->until));
        $this->assertSame('2001:db8:1:2::/64', LoginGuard::address('2001:db8:1:2:aaaa::1'));
    }

    public function test_wrong_codes_count_and_a_new_password_opens_the_account(): void
    {
        foreach (range(1, 3) as $i) {
            event(new TwoFactorAuthenticationFailed($this->user));
        }
        $this->assertSame(1, LoginBlock::inForce()->where('kind', 'account')->count());
        $this->user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->withSession(['login.id' => $this->user->id])->post('/login-management/code', ['code' => '123456'])->assertSessionHasErrors('code');
        event(new PasswordReset($this->user));
        $this->assertSame(0, LoginBlock::inForce()->count());
    }

    public function test_administrators_manage_blocks_and_limits(): void
    {
        $this->actingAs($this->user)->get('/office/system/login')->assertForbidden();
        $this->post('/office/system/login/blocks', ['ip' => '8.8.8.8', 'reason' => 'x'])->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin)->put('/office/system/login', ['login_account_tries' => 1, 'login_address_tries' => 20, 'login_minutes' => 30])->assertSessionHasErrors('login_account_tries');
        $this->put('/office/system/login', ['login_account_tries' => 6, 'login_address_tries' => 20, 'login_minutes' => 45])->assertSessionHasNoErrors();
        $this->assertSame(['login_account_tries' => 6, 'login_address_tries' => 20, 'login_minutes' => 45], LoginGuard::limits());

        $this->post('/office/system/login/blocks', ['ip' => '127.0.0.1', 'reason' => 'me'])->assertSessionHasErrors('ip');
        $this->post('/office/system/login/blocks', ['ip' => '8.8.8.8', 'reason' => 'Attack'])->assertSessionHasNoErrors();
        $this->post('/office/system/login/blocks', ['ip' => '8.8.8.8', 'reason' => 'Again'])->assertSessionHasErrors('ip');
        $this->get('/office/system/login')->assertOk()->assertInertia(fn ($p) => $p->has('blocks.data', 1)->where('blocks.data.0.name', '8.8.8.8')->where('counts.blocked', 1));
        $block = LoginBlock::sole();
        auth()->logout();
        $this->try('8.8.8.8', 'password')->assertSessionHasErrors('email');

        $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->delete("/office/system/login/blocks/{$block->id}")->assertSessionHasNoErrors();
        $this->delete("/office/system/login/blocks/{$block->id}")->assertStatus(422);
        $this->get('/office/system/login?status=past')->assertInertia(fn ($p) => $p->has('blocks.data', 1)->where('blocks.data.0.lifter', $admin->name));

        LoginBlock::create(['kind' => 'account', 'value' => $admin->email, 'user_id' => $admin->id, 'until' => now()->addHour(), 'created_at' => now()]);
        $this->artisan('office:unblock', ['who' => $admin->email])->assertSuccessful();
        $this->assertSame(0, LoginBlock::inForce()->count());
    }
}
