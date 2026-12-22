<?php

namespace Database\Seeders;

use App\Models\Channel;
use App\Models\LeaveType;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Roles and starting records every installation needs. Safe to run again after config/office.php changes. */
class OfficeSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $all = config('office.permissions');

        foreach ($all as $name) {
            Permission::findOrCreate($name);
        }

        foreach (config('office.roles') as $role => $permissions) {
            Role::findOrCreate($role)->syncPermissions($permissions === ['*'] ? $all : $permissions);
        }

        if (LeaveType::doesntExist()) {
            // Starting values. HR can change them on the Leave page.
            LeaveType::create(['name' => 'Annual leave', 'days_per_year' => 28]);
            LeaveType::create(['name' => 'Sick leave', 'days_per_year' => 63]);
        }

        Channel::firstOrCreate(['name' => 'general'], ['type' => 'public', 'topic' => 'Company-wide conversation']);
    }
}
