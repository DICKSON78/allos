<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\User;

class AdminService
{
    /** @param array{name: string, email: string, password: string} $data */
    public function create(array $data): User
    {
        $user = User::create([...$data, 'email_verified_at' => now()])->assignRole('Admin');
        Channel::firstWhere('name', 'general')?->members()->attach($user);

        return $user;
    }
}
