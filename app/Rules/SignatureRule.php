<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** JSON from the signature pad: a list of lines, or {"typed": "Full Name"} from people who cannot draw. */
class SignatureRule implements ValidationRule
{
    /** @param string|null $name Who signs, when it is not the person signed in. */
    public function __construct(private ?string $name = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $data = is_string($value) && strlen($value) <= 60000 ? json_decode($value, true, 4) : null;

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

    /** @return list<list<int>>|null */
    public static function strokes(string $value): ?array
    {
        $data = json_decode($value, true, 4);

        return isset($data['typed']) ? null : $data;
    }
}
