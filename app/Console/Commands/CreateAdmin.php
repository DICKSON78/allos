<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'office:admin {name} {email}';

    protected $description = 'Create the first administrator account';

    public function handle(): int
    {
        $data = ['name' => $this->argument('name'), 'email' => Str::lower($this->argument('email')), 'password' => (string) $this->secret('Password')];
        $check = Validator::make($data, ['name' => ['required', 'max:255'], 'email' => ['required', 'email', 'unique:users'], 'password' => ['required', Password::defaults()]]);

        if ($check->fails()) {
            foreach ($check->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([...$data, 'email_verified_at' => now()])->assignRole('Admin');
        Channel::firstWhere('name', 'general')?->members()->attach($user);
        $this->info("Administrator {$user->email} created.");

        return self::SUCCESS;
    }
}
