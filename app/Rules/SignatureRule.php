<?php

namespace App\Rules;

use App\Models\SavedSignature;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** JSON from the signature pad: a list of lines, {"typed": "Full Name"} from people who cannot draw, or {"saved": true, "password": "…"} for the signature somebody has drawn before. */
class SignatureRule implements ValidationRule
{
    /** @param string|null $name Who signs, when it is not the person signed in. */
    public function __construct(private ?string $name = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $data = is_string($value) && strlen($value) <= 60000 ? json_decode($value, true, 4) : null;

        if (is_array($data) && isset($data['saved'])) {
            $this->saved(is_string($data['password'] ?? null) ? $data['password'] : '', $fail);

            return;
        }

        if (is_array($data) && isset($data['typed'])) {
            if (! is_string($data['typed']) || mb_strtolower(trim($data['typed'])) !== mb_strtolower(trim((string) ($this->name ?? auth()->user()?->name)))) {
                $fail($this->name === null ? 'Type your full name exactly as it is on your account.' : 'Type your full name exactly as you wrote it above.');
            }

            return;
        }

        if (! is_array($data) || ! array_is_list($data) || $data === []) {
            $fail('Please sign first.');

            return;
        }

        $points = 0;

        foreach ($data as $line) {
            if (! is_array($line) || ! array_is_list($line) || count($line) % 2 || array_filter($line, fn ($n) => ! is_int($n) || $n < 0 || $n > 600)) {
                $fail('The signature could not be read. Please sign again.');

                return;
            }

            $points += count($line) / 2;
        }

        if ($points < 8) {
            $fail('The signature is too short.');
        }
    }

    /** Somebody who finds an open computer cannot sign with it: the password is asked every time. */
    private function saved(string $password, Closure $fail): void
    {
        $user = $this->name === null ? auth()->user() : null;
        $key = "signature:{$user?->id}";

        if (! $user || ! SavedSignature::whereKey($user->id)->exists()) {
            $fail('There is no saved signature. Please sign by hand.');
        } elseif (RateLimiter::tooManyAttempts($key, 5)) {
            $fail('Too many wrong passwords. Try again in a minute.');
        } elseif (! Hash::check($password, $user->password)) {
            RateLimiter::hit($key);
            $fail('This is not your password.');
        } else {
            RateLimiter::clear($key);
        }
    }

    /** @return list<list<int>>|null */
    public static function strokes(string $value): ?array
    {
        $data = json_decode($value, true, 4);

        return match (self::method($value)) {
            'typed' => null,
            'saved' => SavedSignature::findOrFail(auth()->id())->strokes,
            default => $data,
        };
    }

    public static function method(string $value): string
    {
        $data = json_decode($value, true, 4);

        return isset($data['typed']) ? 'typed' : (isset($data['saved']) ? 'saved' : 'drawn');
    }
}
