<?php

namespace Tests;

use App\Models\Project;
use App\Models\User;
use Database\Seeders\OfficeSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    /** What the signature pad sends. */
    protected const SIGNATURE = '[[40,100,60,80,90,120,130,70,180,110,220,90,260,130,300,100]]';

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

    /** Creates a project through the app, so its channel exists too. */
    protected function project(User $owner, array $members = []): Project
    {
        $this->actingAs($owner)->post('/office/projects', [
            'name' => 'Portal', 'key' => 'POR', 'status' => 'active', 'member_ids' => array_map(fn ($u) => $u->id, $members),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Project::firstWhere('key', 'POR');
    }
}
