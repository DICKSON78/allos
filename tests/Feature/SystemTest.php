<?php

namespace Tests\Feature;

use App\Jobs\RunBackup;
use App\Models\Audit;
use App\Models\Backup;
use App\Models\Client;
use App\Models\ErrorReport;
use App\Models\Setting;
use App\Models\SignIn;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\BackupService;
use App\Services\HealthService;
use App\Support\SealedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class SystemTest extends TestCase
{
    use RefreshDatabase;

    private string $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->place = sys_get_temp_dir().'/allos-test-'.getmypid();
        File::ensureDirectoryExists("{$this->place}/second");
        config(['office.backup.path' => "{$this->place}/first"]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->place);
        parent::tearDown();
    }

    public function test_a_backup_is_made_sent_to_a_second_place_and_tested_by_restoring_it(): void
    {
        $admin = $this->person('Admin');
        $this->actingAs($admin)->put('/office/system/backups/settings', ['backup_time' => '02:00', 'backup_keep_days' => 7, 'backup_keep_months' => 3, 'backup_folder' => "{$this->place}/second"])->assertSessionHasErrors('backup_password');
        $this->put('/office/system/backups/settings', ['backup_time' => '02:00', 'backup_keep_days' => 7, 'backup_keep_months' => 3, 'backup_folder' => "{$this->place}/nowhere", 'backup_password' => 'correct horse battery'])->assertSessionHasErrors('backup_folder');
        $this->put('/office/system/backups/settings', ['backup_time' => '02:00', 'backup_keep_days' => 7, 'backup_keep_months' => 3, 'backup_folder' => "{$this->place}/second", 'backup_password' => 'correct horse battery'])->assertSessionHasNoErrors();
        $this->assertNotSame('correct horse battery', Setting::find('backup_password')->value);
        $this->get('/office/system/backups')->assertOk()->assertDontSee('correct horse battery')->assertDontSee(Setting::find('backup_password')->value);

        $this->assertTrue(BackupService::due());
        $this->post('/office/system/backups')->assertSessionHasNoErrors();
        $backup = Backup::sole();
        $this->assertSame('done', $backup->status, (string) $backup->error);
        $this->assertNull($backup->copy_error);
        $this->assertFalse(BackupService::due());
        $copy = "{$this->place}/second/allos-{$backup->name}.allosbackup";
        $this->assertFileExists($copy);
        $this->assertStringNotContainsString('database.sql', (string) file_get_contents($copy));

        $this->post("/office/system/backups/{$backup->id}/check")->assertSessionHasNoErrors();
        $this->assertTrue($backup->refresh()->check_passed, (string) $backup->check_note);

        // A damaged copy does not pass.
        file_put_contents($copy, 'x', FILE_APPEND);
        $this->assertFalse(app(BackupService::class)->check($backup));
        $this->assertStringContainsString('damaged', $backup->check_note);

        $this->delete("/office/system/backups/{$backup->id}")->assertStatus(422);
        $this->get("/office/system/backups/{$backup->id}/download")->assertRedirect('/user/confirm-password');
        $this->withSession(['auth.password_confirmed_at' => time()])->get("/office/system/backups/{$backup->id}/download")->assertOk()->assertDownload();
        $this->actingAs($this->person('HR'))->get('/office/system/backups')->assertForbidden();
    }

    public function test_a_failed_backup_is_reported_and_old_ones_are_removed(): void
    {
        Notification::fake();
        $admin = $this->person('Admin');
        // Writes a part and then stops, as when the connection breaks.
        File::put("{$this->place}/mysqldump", "#!/bin/sh\necho 'CREATE TABLE a'\necho 'Lost connection' >&2\nexit 2\n");
        chmod("{$this->place}/mysqldump", 0755);
        config(['office.backup.programs' => $this->place]);
        $failed = app(BackupService::class)->run();
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('Lost connection', $failed->error);
        $this->assertDirectoryDoesNotExist($failed->folder());
        Notification::assertSentTo($admin, OfficeNotification::class, fn ($n) => $n->title === 'The backup failed' && $n->mail);

        $make = fn (string $day) => tap(Backup::create(['name' => $day, 'status' => 'done']), fn ($b) => DB::table('backups')->where('id', $b->id)->update(['created_at' => $day]));
        $days = [now()->subYears(2), now()->subMonths(2)->startOfMonth()->addDays(3), now()->subMonths(2)->startOfMonth()->addDays(9), now()->subDays(3), now()->subDay()];
        $made = array_map(fn ($d) => $make($d->toDateTimeString())->id, $days);
        app(BackupService::class)->prune();
        $this->assertSame([$made[2], $made[3], $made[4]], Backup::where('status', 'done')->orderBy('id')->pluck('id')->all());
    }

    public function test_sealed_files_need_the_right_password_and_notice_damage(): void
    {
        [$plain, $sealed, $open] = ["{$this->place}/a", "{$this->place}/b", "{$this->place}/c"];

        foreach ([0, 100, 1 << 20, (1 << 20) * 2 + 5] as $size) {
            file_put_contents($plain, $size ? random_bytes($size) : '');
            SealedFile::seal($plain, $sealed, 'a long password');
            SealedFile::open($sealed, $open, 'a long password');
            $this->assertFileEquals($plain, $open);
        }

        // Without its last part the file is refused too.
        file_put_contents($sealed, substr((string) file_get_contents($sealed), 0, -10));
        $this->expectException(RuntimeException::class);
        SealedFile::open($sealed, $open, 'a long password');
    }

    public function test_sensitive_people_must_set_up_their_phone_before_anything_opens(): void
    {
        $finance = $this->person('Finance');
        $staff = $this->person();
        Setting::put(['two_factor' => 'sensitive']);
        $this->actingAs($finance)->get('/office')->assertRedirect('/two-factor');
        $this->getJson('/office/chat')->assertForbidden();
        $this->withSession(['auth.password_confirmed_at' => time()])->get('/two-factor')->assertOk();
        $this->actingAs($staff)->get('/office')->assertOk();
        $finance->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($finance)->get('/office')->assertOk();

        // Somebody with modules of their own is judged by what they can open, not by the name of a role.
        $staff->givePermissionTo('payroll.view');
        $this->actingAs($staff->fresh())->get('/office')->assertRedirect('/two-factor');

        $admin = $this->person('Admin');
        Setting::put(['two_factor' => 'nobody']);
        $this->actingAs($finance)->put('/office/system/security', ['two_factor' => 'nobody'])->assertForbidden();
        $this->actingAs($admin)->put('/office/system/security', ['two_factor' => 'everybody'])->assertSessionHasNoErrors();
        $this->assertSame('everybody', Setting::twoFactor());

        Setting::put(['two_factor' => 'nobody']);
        $this->delete("/office/system/security/{$finance->id}/two-factor")->assertSessionHasNoErrors();
        $this->assertFalse($finance->fresh()->hasEnabledTwoFactorAuthentication());
        $this->delete("/office/system/security/{$admin->id}/two-factor")->assertStatus(422);
    }

    public function test_sign_ins_are_kept_and_a_new_device_is_reported(): void
    {
        Notification::fake();
        $user = $this->person('Staff', ['email' => 'asha@example.com']);
        $chrome = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/140 Safari/537.36'];
        $in = fn (array $headers, string $password = 'password') => $this->withHeaders($headers)->post('/login-management', ['email' => 'asha@example.com', 'password' => $password]);
        $in($chrome, 'wrong');
        $this->assertGuest();
        $in($chrome);
        $this->assertAuthenticated();
        $this->post('/logout');
        Notification::assertNothingSent();
        $in(['User-Agent' => 'Mozilla/5.0 (iPhone) Safari/604.1']);
        Notification::assertSentTo($user, OfficeNotification::class, fn ($n) => $n->title === 'New sign-in to your account');
        $this->assertSame(['wrong_password', 'signed_in', 'signed_out', 'signed_in'], SignIn::orderBy('id')->pluck('result')->all());
        $this->assertSame('Chrome on Windows', SignIn::first()->device);

        $this->actingAs($user)->get('/office/audit/sign-ins')->assertForbidden();
        $this->actingAs($this->person('Director'))->get('/office/audit/sign-ins?result=wrong_password')->assertOk()->assertInertia(fn ($p) => $p->has('rows.data', 1));
    }

    public function test_people_end_their_own_sessions_only(): void
    {
        $user = $this->person();
        $other = $this->person();
        foreach (['mine' => $user, 'theirs' => $other] as $id => $u) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
        }
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/settings/security')->assertOk()->assertInertia(fn ($p) => $p->has('sessions', 1)->where('sessions.0.id', hash('sha256', 'mine')));
        $this->delete('/settings/sessions/'.hash('sha256', 'theirs'))->assertNotFound();
        $this->delete('/settings/sessions/'.hash('sha256', 'mine'))->assertSessionHasNoErrors();
        $this->assertSame(['theirs'], DB::table('sessions')->pluck('id')->all());
        $this->actingAs($this->person('Admin'))->delete("/office/system/security/{$other->id}/sessions")->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('sessions')->count());
    }

    public function test_every_change_is_in_the_audit_log_without_secrets(): void
    {
        $manager = $this->person('Manager');
        $this->actingAs($manager);
        $client = Client::create(['name' => 'Blue Ltd']);
        $client->update(['name' => 'Green Ltd']);
        $client->delete();
        $rows = Audit::where('subject_type', 'Client')->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $rows->pluck('event')->all());
        $this->assertSame(['name' => ['Blue Ltd', 'Green Ltd']], $rows[1]->changes);
        $this->assertSame($manager->name, $rows[1]->actor);

        $manager->update(['password' => 'a new password']);
        $this->assertSame(['password' => ['•••', '•••']], Audit::where(['subject_type' => 'User', 'event' => 'updated', 'subject_id' => $manager->id])->latest('id')->first()->changes);
        $this->get('/office/audit')->assertForbidden();

        $director = $this->person('Director');
        $this->actingAs($director)->get('/office/audit?type=Client&q=Green')->assertOk()->assertInertia(fn ($p) => $p->has('audits.data', 2));
        $this->assertStringContainsString('Green Ltd', $this->get('/office/audit/export?type=Client')->streamedContent());
        $this->assertTrue(Audit::where(['event' => 'exported', 'user_id' => $director->id])->exists());
        // Without salaries, the changes to salaries stay closed.
        $director->syncRoles(['Staff'])->givePermissionTo('audit.view');
        Audit::insert(['event' => 'updated', 'subject_type' => 'SalaryRevision', 'changes' => json_encode(['basic_salary' => [1, 987654]]), 'created_at' => now()]);
        $this->actingAs($director->fresh())->get('/office/audit?type=SalaryRevision')->assertOk()->assertDontSee('987654');

        $this->expectException(LogicException::class);
        $rows[0]->delete();
    }

    public function test_errors_are_counted_and_reported_once(): void
    {
        Notification::fake();
        $admin = $this->person('Admin');
        $break = fn () => report(new RuntimeException('Broken pipe'));
        $break();
        $break();
        $row = ErrorReport::sole();
        $this->assertSame(2, $row->count);
        $this->assertStringContainsString('SystemTest.php', $row->place);
        Notification::assertSentToTimes($admin, OfficeNotification::class, 1);
        $this->actingAs($admin)->get('/office/system/errors')->assertOk()->assertInertia(fn ($p) => $p->has('errors.data', 1));
        $this->post("/office/system/errors/{$row->id}/resolve")->assertSessionHasNoErrors();
        $this->assertNotNull($row->refresh()->resolved_at);
        $break();
        $this->assertNull($row->refresh()->resolved_at);

        $this->actingAs($this->person())->postJson('/office/system/errors/report', ['message' => 'x is undefined', 'stack' => "Error\n at https://a.b/build/assets/chat-1.js:10:3"])->assertOk();
        $this->assertSame('chat-1.js:10', ErrorReport::firstWhere('source', 'browser')->place);
    }

    public function test_health_shows_whether_the_scheduler_and_the_queue_run(): void
    {
        $admin = $this->person('Admin');
        $state = fn (string $name) => collect(HealthService::checks())->firstWhere('name', $name)['state'];
        $this->assertSame('failed', $state('Scheduler'));
        HealthService::beat();
        $this->assertSame('good', $state('Scheduler'));
        $this->assertSame('good', $state('Background work'));
        $this->travel(12)->minutes();
        $this->assertSame('failed', $state('Scheduler'));
        $this->actingAs($admin)->get('/office/system')->assertOk();
        $this->get('/office/system/security')->assertOk();
        Queue::fake();
        $this->post('/office/system/backups')->assertSessionHasNoErrors();
        Queue::assertPushed(RunBackup::class);
        Cache::flush();
    }

    public function test_pages_carry_security_headers_and_errors_look_like_the_site(): void
    {
        $this->get('/')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/no-such-page')->assertNotFound()->assertInertia(fn ($p) => $p->component('site/error')->where('status', 404));
        $staff = $this->person();
        $this->actingAs($staff)->get('/office/settings')->assertForbidden()->assertInertia(fn ($p) => $p->component('site/error')->where('office', true));
        // A button that is refused keeps the person on the page and says why.
        $this->withHeaders(['X-Inertia' => 'true'])->from('/office')->put('/office/system/security', ['two_factor' => 'nobody'])->assertRedirect('/office');
        $this->assertTrue(User::whereKey($staff->id)->exists());
    }

    public function test_live_events_also_work_without_reverb(): void
    {
        config(['broadcasting.default' => 'poll']);
        require base_path('routes/channels.php');
        $a = $this->person();
        $b = $this->person();
        $ask = fn (User $u, string $page, ?int $after, array $channels, array $sent = []) => $this->actingAs($u)->postJson('/office/live', ['page' => $page, 'after' => $after, 'channels' => $channels, 'sent' => $sent])->assertOk()->json();
        $first = $ask($a, 'page-of-a', null, ["private-App.Models.User.{$a->id}", "private-App.Models.User.{$b->id}", 'presence-office']);
        $this->assertSame(["private-App.Models.User.{$b->id}"], $first['refused']);
        $this->assertCount(1, $first['members']['presence-office']);
        $this->assertCount(2, $ask($b, 'page-of-b', null, ['presence-office'])['members']['presence-office']);

        $a->notify(new OfficeNotification('Hello', 'There', '/office'));
        $next = $ask($a, 'page-of-a', $first['after'], ["private-App.Models.User.{$a->id}", 'presence-office']);
        $this->assertSame('Hello', $next['events'][0]['data']['title']);
        $this->assertGreaterThan($first['after'], $next['after']);

        // What a page sends reaches the others, not itself, and only in its own channels.
        $ask($b, 'page-of-b', $next['after'], ['presence-office'], [['channel' => 'office', 'event' => 'wave', 'data' => ['x' => "1\r\n"]], ['channel' => "App.Models.User.{$a->id}", 'event' => 'fake', 'data' => []]]);
        $events = array_column($ask($a, 'page-of-a', $next['after'], ["private-App.Models.User.{$a->id}", 'presence-office'])['events'], 'data', 'event');
        $this->assertSame(['x' => "1\r\n"], $events['client-wave']);
        $this->assertArrayNotHasKey('client-fake', $events);

        // A page that is closed is gone after a while.
        $this->travel(2)->minutes();
        $this->assertCount(1, $ask($a, 'page-of-a', $next['after'], ['presence-office'])['members']['presence-office']);
    }
}
