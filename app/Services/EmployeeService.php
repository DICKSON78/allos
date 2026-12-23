<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Opens the accounts of employees. The first password is shown once, and its owner has to replace it. */
class EmployeeService
{
    /**
     * @param  array<string, mixed>  $data  columns of the user
     * @return array{user: User, account: array{name: string, email: string, password: string}}
     */
    public function create(User $by, array $data, ?string $role = null): array
    {
        $password = self::password();
        $user = DB::transaction(function () use ($by, $data, $role, $password) {
            $user = User::create([
                ...$data, 'email' => Str::lower($data['email']), 'password' => $password, 'email_verified_at' => now(), 'must_change_password' => true,
                'started_on' => $data['started_on'] ?? today(),
            ]);
            Access::give($by, $user, $role ?? 'Staff');
            Channel::where('name', 'general')->where('type', 'public')->first()?->members()->attach($user);

            return $user;
        });

        if ($role === null) {
            Notification::send(User::active()->permission('users.manage')->whereKeyNot($by->id)->get(),
                new OfficeNotification('Set the access of a new employee', "{$user->name} starts with the role Staff.", "/office/access?person={$user->id}", mail: true));
        }

        return ['user' => $user, 'account' => ['name' => $user->name, 'email' => $user->email, 'password' => $password]];
    }

    /** @return array{name: string, email: string, password: string} */
    public function newPassword(User $user): array
    {
        $password = self::password();
        $user->update(['password' => $password, 'must_change_password' => true, 'remember_token' => null]);
        DB::table('sessions')->where('user_id', $user->id)->delete();

        return ['name' => $user->name, 'email' => $user->email, 'password' => $password];
    }

    /** Easy to read out: no letters that look like numbers. */
    private static function password(): string
    {
        do {
            $password = implode('-', array_map(fn () => Str::of(Str::password(4, symbols: false))->replaceMatches('/[0O1lI]/', fn () => (string) random_int(2, 9)), range(1, 3)));
        } while (! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password) || ! preg_match('/\d/', $password));

        return $password;
    }
}
