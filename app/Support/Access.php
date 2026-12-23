<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** Who may open which module. A person has a role, or a list of their own that was made from a role. */
class Access
{
    /** Whoever holds one of these can reach everything else, so only a full administrator gives them away. */
    private const POWERS = ['users.manage', 'settings.manage', 'audit.view'];

    /** Whether this person has to use a code from the phone at each sign-in, by the rule of the company. */
    public static function needsTwoFactor(User $user): bool
    {
        return match (Setting::twoFactor()) {
            'everybody' => true,
            'sensitive' => $user->getAllPermissions()->pluck('name')->intersect(config('office.sensitive'))->isNotEmpty(),
            default => false,
        };
    }

    /** @return list<string> the usual roles in their order, then the ones made here */
    public static function roles(): array
    {
        $names = Role::orderBy('name')->pluck('name')->all();

        return [...array_values(array_intersect(array_keys(config('office.roles')), $names)), ...array_values(array_diff($names, array_keys(config('office.roles'))))];
    }

    /** What somebody needs for an address of the office. Null when everybody may open it, or the route asks by itself. */
    public static function needed(string $path): ?string
    {
        foreach (config('office.modules') as $module) {
            if (in_array($path, $module['paths'] ?? [], true)) {
                return $module['open'];
            }
        }

        return null;
    }

    /**
     * Nobody can work in a module that they cannot open.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function complete(array $permissions): array
    {
        foreach (config('office.modules') as $module) {
            if ($module['open'] && array_intersect(array_keys($module['permissions'] ?? []), $permissions)) {
                $permissions[] = $module['open'];
            }
        }

        return array_values(array_unique(array_intersect($permissions, config('office.permissions'))));
    }

    /** @param list<string>|null $permissions a list for this person alone, or null for what the role gives */
    public static function give(User $by, User $user, string $role, ?array $permissions = null): void
    {
        if ($permissions !== null) {
            if ($role === 'Admin') {
                throw ValidationException::withMessages(['role' => 'An administrator has every module. Choose another role to start from.']);
            }

            $permissions = self::complete($permissions);
        }

        self::mayGive($by, $role, $permissions ?? []);
        self::mayTouch($by, $user);

        DB::transaction(function () use ($user, $role, $permissions) {
            $user->syncRoles($permissions === null ? [$role] : []);
            $user->syncPermissions($permissions ?? []);
            $user->forceFill(['custom_role' => $permissions === null ? null : $role])->save();
        });
    }

    /** @param list<string> $permissions */
    public static function mayGive(User $by, string $role, array $permissions): void
    {
        $powers = Role::where('name', $role)->first()?->permissions->pluck('name')->all() ?? [];

        if (! $by->hasRole('Admin') && ($role === 'Admin' || array_intersect(self::POWERS, [...$permissions, ...$powers]))) {
            throw ValidationException::withMessages(['role' => 'Only an administrator can give this access.']);
        }
    }

    public static function mayTouch(User $by, User $user): void
    {
        if (! $by->hasRole('Admin') && ($user->hasRole('Admin') || $user->getAllPermissions()->pluck('name')->intersect(self::POWERS)->isNotEmpty())) {
            throw ValidationException::withMessages(['role' => 'Only an administrator can change this account.']);
        }
    }
}
