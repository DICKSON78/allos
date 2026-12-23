<?php

namespace App\Console\Commands;

use App\Models\LoginBlock;
use App\Models\User;
use App\Services\LoginGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** The way back in when the only administrator is blocked. */
class Unblock extends Command
{
    protected $signature = 'office:unblock {who? : An email or an address (IP). Without it, everything is unblocked}';

    protected $description = 'Let people sign in again after too many wrong tries';

    public function handle(): int
    {
        $who = Str::lower((string) $this->argument('who'));
        $blocks = LoginBlock::inForce()->when($who, fn ($q) => $q->where(fn ($q) => $q->whereIn('value', [$who, LoginGuard::address($who)])->orWhere('user_id', User::where('email', $who)->value('id') ?? 0)))->get();
        $blocks->each(fn ($b) => LoginGuard::lift($b));
        $this->info("Unblocked: {$blocks->count()}. The sign-in page is ".route('login'));

        return self::SUCCESS;
    }
}
