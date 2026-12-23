<?php

namespace Database\Seeders;

use App\Models\Channel;
use App\Models\LeaveType;
use App\Models\Shift;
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

        foreach (config('office.roles') as $name => $permissions) {
            // A role that is there already may have been changed on the page Access.
            if ($permissions === ['*'] || Role::where('name', $name)->doesntExist()) {
                Role::findOrCreate($name)->syncPermissions($permissions === ['*'] ? $all : $permissions);
            }
        }

        if (LeaveType::doesntExist()) {
            foreach (config('office.leave') as $type) {
                LeaveType::create($type);
            }
        }

        if (Shift::doesntExist()) {
            Shift::create(['name' => 'Office hours', 'starts_at' => '08:00', 'ends_at' => '17:00', 'break_minutes' => 60, 'grace_minutes' => 10, 'days' => [1, 2, 3, 4, 5], 'is_default' => true]);
        }

        Channel::firstOrCreate(['name' => 'general'], ['type' => 'public', 'topic' => 'Company-wide conversation']);
    }
}
