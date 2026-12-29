<?php

namespace Tests;

use App\Models\Applicant;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\OfficeSeeder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Features;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    /** What the signature pad sends. */
    protected const SIGNATURE = '[[40,100,60,80,90,120,130,70,180,110,220,90,260,130,300,100]]';

    private static ?bool $marked = null;

    /** Building every table takes most of the time, so a test database is used again until a migration changes. */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if (self::$marked !== true) {
            $version = hash('xxh128', implode('', array_map(fn ($f) => $f.md5_file($f), glob(database_path('migrations/*.php')) ?: [])));

            if (RefreshDatabaseState::$migrated) {
                // Built by this run: remember which migrations it has.
                Schema::create('test_schema', fn ($t) => $t->string('version'));
                DB::table('test_schema')->insert(['version' => $version]);
                self::$marked = true;
            } elseif (self::$marked === null && Schema::hasTable('test_schema') && DB::table('test_schema')->value('version') === $version && ! DB::table('users')->exists() && ! DB::table('roles')->exists()) {
                RefreshDatabaseState::$migrated = self::$marked = true;
            } else {
                self::$marked = false;
            }
        }

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function person(string $role = 'Staff', array $attributes = []): User
    {
        if (! Role::exists()) {
            $this->seed(OfficeSeeder::class);
        }

        return User::factory()->create($attributes)->assignRole($role);
    }

    /** Somebody who looks for a job: no user of the office. */
    protected function applicant(array $attributes = []): Applicant
    {
        return Applicant::create([
            'name' => 'Asha Juma', 'email' => 'asha@example.com', 'phone' => '0700', 'password' => 'password', 'consented_at' => now(), 'email_verified_at' => now(), ...$attributes,
        ]);
    }

    /** Signs in to the portal only. actingAs() would make this guard the usual one, which the app never does. */
    protected function asApplicant(Applicant $applicant): static
    {
        // The session of the one before does not fit.
        app('session')->forget('applicant_password');
        auth('applicant')->setUser($applicant);

        return $this;
    }

    /** Creates a project through the app, so its channel exists too. */
    protected function project(User $owner, array $members = []): Project
    {
        $this->actingAs($owner)->post('/office/projects', [
            'name' => 'Portal', 'key' => 'POR', 'status' => 'active', 'member_ids' => array_map(fn ($u) => $u->id, $members),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Project::firstWhere('key', 'POR');
    }
}
