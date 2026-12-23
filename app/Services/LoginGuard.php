<?php

namespace App\Services;

use App\Models\LoginBlock;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stops people and programs that guess passwords.
 *
 * Each browser that signed in once keeps an encrypted cookie. Wrong tries from strangers block the address
 * and the account for strangers only, so nobody can lock a colleague out of a computer that they already use.
 */
class LoginGuard
{
    public const COOKIE = 'allos_device';

    /** Wrong tries are counted together for this long. */
    private const WINDOW = 3600;

    private const LONGEST = 1440;

    /** @return array{login_account_tries: int, login_address_tries: int, login_minutes: int} */
    public static function limits(): array
    {
        $defaults = config('office.login');

        return array_map(intval(...), [...$defaults, ...Setting::whereIn('key', array_keys($defaults))->pluck('value', 'key')->all()]);
    }

    /** Whether somebody of the office signed in with this browser before. Only then do we show where the sign-in page is. */
    public static function knows(Request $request): bool
    {
        return self::device($request) !== null;
    }

    public static function remember(User $user): void
    {
        $device = self::device(request()) ?? ['id' => Str::random(32), 'users' => []];
        // The people who share this browser, the last ones first.
        $device['users'] = array_slice(array_values(array_unique([$user->id, ...$device['users']])), 0, 20);
        Cookie::queue(cookie(self::COOKIE, (string) json_encode($device), 60 * 24 * 365, secure: request()->isSecure(), httpOnly: true, sameSite: 'lax'));
    }

    /** @throws ValidationException when this address or account has to wait */
    public static function check(string $email, ?User $user, string $field = 'email'): void
    {
        $known = self::key($user);
        $block = LoginBlock::inForce()->where(function ($q) use ($email, $known) {
            $q->where(fn ($q) => $q->where(['kind' => 'address', 'value' => self::address((string) request()->ip())])->when($known, fn ($q) => $q->where('automatic', false)));
            $known ? $q->orWhere(fn ($q) => $q->where(['kind' => 'device', 'value' => $known])) : $q->orWhere(fn ($q) => $q->where(['kind' => 'account', 'value' => self::email($email)]));
        })->orderByRaw('until IS NULL DESC')->orderByDesc('until')->first();

        if (! $block) {
            return;
        }

        $block->increment('refused');
        // The same words whether the account exists or not.
        $wait = $block->until ? 'Try again in '.$block->until->diffForHumans(null, true).', or ask an administrator.' : 'Ask an administrator.';
        throw ValidationException::withMessages([$field => "Too many wrong tries. {$wait}"]);
    }

    public static function failed(string $email, ?User $user): void
    {
        $limits = self::limits();

        if ($known = self::key($user)) {
            self::count('device', $known, $limits['login_account_tries'], $limits['login_minutes'], $user);

            return;
        }

        self::count('account', self::email($email), $limits['login_account_tries'], $limits['login_minutes'], $user);
        self::count('address', self::address((string) request()->ip()), $limits['login_address_tries'], $limits['login_minutes'], null);
    }

    /** Call this before the browser is remembered. */
    public static function succeeded(User $user): void
    {
        $known = self::key($user);
        RateLimiter::clear($known ? self::counter('device', $known) : self::counter('account', self::email($user->email)));
    }

    /** Whoever can read the mail of the account may choose a new password and come in. */
    public static function freed(User $user): void
    {
        LoginBlock::inForce()->where('automatic', true)->whereIn('kind', ['account', 'device'])->where('user_id', $user->id)->get()->each(fn ($b) => self::lift($b));
        RateLimiter::clear(self::counter('account', self::email($user->email)));
    }

    public static function lift(LoginBlock $block, ?User $by = null): void
    {
        $block->update(['lifted_at' => now(), 'lifted_by' => $by?->id]);
        RateLimiter::clear(self::counter($block->kind, $block->value));
    }

    /** One subscriber gets a whole network of IPv6 addresses, so the network counts as one address. */
    public static function address(string $ip): string
    {
        $packed = @inet_pton($ip);

        return $packed !== false && strlen($packed) === 16 ? inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64' : $ip;
    }

    /** Takes as long as a real check, so the time of an answer does not tell which accounts exist. */
    public static function pretend(string $password): void
    {
        Hash::check($password, Cache::rememberForever('login:nobody', fn () => Hash::make(Str::random(40))));
    }

    private static function count(string $kind, string $value, int $limit, int $minutes, ?User $user): void
    {
        $tries = RateLimiter::hit(self::counter($kind, $value), self::WINDOW);

        if ($tries < $limit || LoginBlock::inForce()->where(['kind' => $kind, 'value' => $value])->exists()) {
            return;
        }

        // Whoever comes back after a block waits twice as long each time, up to a day.
        $before = LoginBlock::where(['kind' => $kind, 'value' => $value, 'automatic' => true])->whereNull('lifted_at')->where('created_at', '>', now()->subWeek())->count();
        $minutes = min(self::LONGEST, $minutes * 2 ** min($before, 10));
        LoginBlock::create(['kind' => $kind, 'value' => $value, 'user_id' => $user?->id, 'tries' => $tries, 'ip' => request()->ip(), 'until' => now()->addMinutes($minutes), 'created_at' => now()]);
        RateLimiter::clear(self::counter($kind, $value));

        if ($user && Cache::add("login:told:{$user->id}", true, now()->addHours(6))) {
            $user->notify(new OfficeNotification('Somebody tries to get into your account', "There were {$tries} wrong tries from ".request()->ip().'. New devices have to wait. Devices that you already use still work. If this was not you, choose a new password that you use nowhere else.', '/settings/security', mail: true));
        }

        // An attack from many addresses is one message, not a thousand.
        if (Cache::add('login:told', true, now()->addHour())) {
            Notification::send(User::active()->permission('settings.manage')->get(), new OfficeNotification('Sign-ins were blocked', ($kind === 'address' ? "The address {$value}" : 'The account '.($user->email ?? $value))." had {$tries} wrong tries and is blocked for a while.", '/office/system/login', mail: true));
        }
    }

    private static function counter(string $kind, string $value): string
    {
        return "wrong:{$kind}:".sha1($value);
    }

    private static function email(string $email): string
    {
        return Str::limit(Str::lower(trim($email)), 250, '');
    }

    /** This browser together with this person, when they signed in here before. */
    private static function key(?User $user): ?string
    {
        $device = $user ? self::device(request()) : null;

        return $device && in_array($user->id, $device['users'], true) ? "{$device['id']}:{$user->id}" : null;
    }

    /** @return array{id: string, users: list<int>}|null */
    private static function device(Request $request): ?array
    {
        $value = $request->cookie(self::COOKIE);
        $device = is_string($value) ? json_decode($value, true) : null;

        return is_array($device) && is_string($device['id'] ?? null) && is_array($device['users'] ?? null) ? $device : null;
    }
}
