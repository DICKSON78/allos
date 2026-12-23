<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Exactly one emoji, including flags, families and keycaps. */
class EmojiRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $sign = '[\x{1F000}-\x{1F1E5}\x{1F200}-\x{1F3FA}\x{1F400}-\x{1FAFF}\x{2190}-\x{2BFF}\x{3030}\x{303D}\x{3297}\x{3299}\x{A9}\x{AE}\x{203C}\x{2049}\x{2122}\x{2139}][\x{FE0F}\x{1F3FB}-\x{1F3FF}]?[\x{E0020}-\x{E007F}]*';
        // A flag, a keycap, or one or more signs joined into one picture.
        $emoji = "/^(?:[\\x{1F1E6}-\\x{1F1FF}]{2}|[0-9#*]\\x{FE0F}?\\x{20E3}|{$sign}(?:\\x{200D}{$sign})*)$/u";
        $ok = is_string($value) && mb_strlen($value) <= 16 && preg_match($emoji, $value) === 1;

        if (! $ok) {
            $fail('Choose one emoji.');
        }
    }
}
